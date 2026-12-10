<?php

namespace App\Domain\Inspections;

use App\Domain\Deposits\Deposits;
use App\Domain\Documents\DocumentFacts;
use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Domain\Fleet\UnitAssignment;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Fleet\WebpImageStore;
use App\Domain\Reservations\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\InspectionPhoto;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The 5-step inspection (spec Admin §7): 1 car & miles, 2 quick check, 3 damage, 4 condition, 5 sign.
 * Each step saves on its own so staff can resume. Finishing a pickup sends the car out; finishing a
 * return brings it back to cleaning with its new miles.
 */
final class Inspections
{
    public const DISK = 'inspections';

    public const MAX_EDGE = 2000;

    public function __construct(private readonly WebpImageStore $webp, private readonly Deposits $deposits, private readonly PickupReadiness $readiness) {}

    /**
     * Starts the inspection, or returns the one already in progress. A pickup needs everything PickupReadiness
     * lists; only the Owner may go ahead without it, with a written reason that is kept in the activity log.
     */
    public function start(Reservation $reservation, InspectionKind $kind, User $by, ?string $overrideReason = null): Inspection
    {
        $open = $reservation->inspections()->where('kind', $kind)->where('status', InspectionStatus::InProgress)->first();
        if ($open !== null) {
            return $open;
        }

        $pickup = $this->completed($reservation, InspectionKind::Pickup);
        if ($kind === InspectionKind::Return && $pickup === null) {
            throw ValidationException::withMessages(['kind' => 'Do the pickup inspection first. The return is compared with it.']);
        }
        if ($this->completed($reservation, $kind) !== null) {
            throw ValidationException::withMessages(['kind' => 'The '.strtolower($kind->label()).' inspection is already done.']);
        }

        if ($kind === InspectionKind::Pickup) {
            $this->guardReady($reservation, $by, $overrideReason);
        }

        $vehicleId = $kind === InspectionKind::Return ? $pickup->vehicle_id : $reservation->vehicle_id;
        $carried = $pickup !== null ? $pickup->damages : collect();

        return DB::transaction(function () use ($reservation, $kind, $by, $vehicleId, $carried) {
            $inspection = $reservation->inspections()->create([
                'kind' => $kind,
                'status' => InspectionStatus::InProgress,
                'step' => 1,
                'vehicle_id' => $vehicleId,
                'conditions' => InspectionChecklist::defaultConditions(),
                'cleanliness' => 'good',
                'started_by' => $by->id,
            ]);

            // Damage already marked at pickup shows on the return, so only new damage is charged.
            foreach ($carried as $damage) {
                $inspection->damages()->create($damage->only(['number', 'side', 'x', 'y', 'kind', 'part', 'note']) + ['carried_from_id' => $damage->id]);
            }
            activity()->performedOn($reservation)->causedBy($by)->log($kind->label().' inspection started');

            return $inspection;
        });
    }

    private function guardReady(Reservation $reservation, User $by, ?string $overrideReason): void
    {
        $missing = $this->readiness->missing($reservation);
        if ($missing === []) {
            return;
        }
        if ($overrideReason === null) {
            throw ValidationException::withMessages(['pickup' => 'Not ready for pickup: '.implode('; ', $missing).'.']);
        }
        if (! $by->hasRole(StaffRole::Owner->value)) {
            throw ValidationException::withMessages(['overrideReason' => 'Only the owner can start a pickup anyway.']);
        }
        if (trim($overrideReason) === '') {
            throw ValidationException::withMessages(['overrideReason' => 'Write why the pickup goes ahead anyway.']);
        }
        activity()->performedOn($reservation)->causedBy($by)
            ->withProperties(['missing' => $missing, 'reason' => trim($overrideReason)])
            ->log('Pickup started anyway');
    }

    public function completed(Reservation $reservation, InspectionKind $kind): ?Inspection
    {
        return $reservation->inspections()->where('kind', $kind)->where('status', InspectionStatus::Completed)->latest('id')->first();
    }

    /** Step 1. */
    public function saveCarAndMiles(Inspection $inspection, int $vehicleId, int $odometer, Fuel $fuel, ?UploadedFile $dashboardPhoto): void
    {
        $this->guardOpen($inspection);
        $vehicle = Vehicle::query()->findOrFail($vehicleId);
        $r = $inspection->reservation;
        if ($inspection->kind === InspectionKind::Pickup && $vehicle->vehicle_class_id !== $r->vehicle_class_id && $vehicle->id !== $r->vehicle_id) {
            // A similar car of another class: only when none of the booked class is free (UnitAssignment checks and logs it).
            try {
                app(UnitAssignment::class)->assign($r, $vehicle, $inspection->creator ?? User::query()->firstOrFail());
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['vehicleId' => (string) collect($e->errors())->flatten()->first()]);
            }
        }
        if ($inspection->kind === InspectionKind::Return) {
            $pickup = $this->completed($inspection->reservation, InspectionKind::Pickup);
            if ($pickup?->odometer !== null && $odometer < $pickup->odometer) {
                throw ValidationException::withMessages(['odometer' => 'At pickup the car showed '.number_format($pickup->odometer).' miles. Check the dashboard again.']);
            }
        }
        if ($dashboardPhoto === null && ! $inspection->photos()->where('kind', 'dashboard')->exists()) {
            throw ValidationException::withMessages(['dashboardPhoto' => 'Take a photo of the dashboard. It is the proof of the miles and fuel.']);
        }

        DB::transaction(function () use ($inspection, $vehicle, $odometer, $fuel, $dashboardPhoto) {
            if ($dashboardPhoto !== null) {
                $inspection->photos()->where('kind', 'dashboard')->get()->each(fn (InspectionPhoto $p) => $this->deletePhoto($p));
                $this->storePhoto($inspection, 'dashboard', $dashboardPhoto);
            }
            $inspection->update(['vehicle_id' => $vehicle->id, 'odometer' => $odometer, 'fuel' => $fuel, 'step' => max($inspection->step, 2)]);
            if ($inspection->kind === InspectionKind::Pickup) {
                $inspection->reservation->update(['vehicle_id' => $vehicle->id]);
            }
        });
    }

    /**
     * Step 2. "Yes, all good" marks all 15 OK; otherwise only the ones marked "issue" are wrong.
     *
     * @param  array<string, string>  $results
     */
    public function saveQuickCheck(Inspection $inspection, array $results, ?string $note): void
    {
        $this->guardOpen($inspection);
        $checks = collect(InspectionChecklist::checks())->map(fn ($_, string $key) => ($results[$key] ?? 'ok') === 'issue' ? 'issue' : 'ok')->all();
        $inspection->update(['checks' => $checks, 'check_note' => $note !== null && trim($note) !== '' ? trim($note) : null, 'step' => max($inspection->step, 3)]);
    }

    /**
     * Step 3: one marker on a side of the diagram, with optional photos and (on a return) the repair cost.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function addDamage(Inspection $inspection, string $side, float $x, float $y, string $kind, ?string $part, ?string $note, ?int $costCents, array $photos = []): InspectionDamage
    {
        $this->guardOpen($inspection);
        if (! isset(InspectionChecklist::SIDES[$side]) || ! isset(InspectionChecklist::DAMAGE_KINDS[$kind])) {
            throw new InvalidArgumentException('Unknown side or damage kind.');
        }

        return DB::transaction(function () use ($inspection, $side, $x, $y, $kind, $part, $note, $costCents, $photos) {
            $damage = $inspection->damages()->create([
                'number' => (int) $inspection->damages()->max('number') + 1,
                'side' => $side,
                'x' => max(0, min(100, $x)),
                'y' => max(0, min(100, $y)),
                'kind' => $kind,
                'part' => $part !== null && trim($part) !== '' ? Str::limit(trim($part), 80, '') : null,
                'note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 500, '') : null,
                'cost_cents' => $costCents,
            ]);
            foreach ($photos as $photo) {
                $this->storePhoto($inspection, 'damage', $photo, $damage);
            }

            return $damage;
        });
    }

    public function removeDamage(Inspection $inspection, int $damageId): void
    {
        $this->guardOpen($inspection);
        $damage = $inspection->damages()->whereKey($damageId)->whereNull('carried_from_id')->firstOrFail();
        $damage->photos->each(fn (InspectionPhoto $p) => $this->deletePhoto($p));
        $damage->delete();
    }

    public function damageDone(Inspection $inspection): void
    {
        $this->guardOpen($inspection);
        $inspection->update(['step' => max($inspection->step, 4)]);
    }

    /**
     * Step 4: 14 areas (Good by default; a cost only on Fair or Poor) and how clean the car is.
     *
     * @param  array<string, array{rating?: string, cost_cents?: int|null, note?: string|null}>  $areas
     */
    public function saveCondition(Inspection $inspection, array $areas, string $cleanliness): void
    {
        $this->guardOpen($inspection);
        $conditions = collect(InspectionChecklist::areas())->map(function ($_, string $key) use ($areas) {
            $rating = $areas[$key]['rating'] ?? 'good';
            $rating = isset(InspectionChecklist::RATINGS[$rating]) ? $rating : 'good';
            $note = trim((string) ($areas[$key]['note'] ?? ''));

            return [
                'rating' => $rating,
                'cost_cents' => $rating === 'good' ? null : ($areas[$key]['cost_cents'] ?? null),
                'note' => $note === '' ? null : Str::limit($note, 300, ''),
            ];
        })->all();

        $inspection->update([
            'conditions' => $conditions,
            'cleanliness' => isset(InspectionChecklist::RATINGS[$cleanliness]) ? $cleanliness : 'good',
            'step' => max($inspection->step, 5),
        ]);
    }

    /**
     * The renter's signature from an agreement they signed online, for a pickup; null otherwise.
     *
     * @return list<list<array{0: float|int, 1: float|int}>>|null
     */
    public function onlineAgreementSignature(Inspection $inspection): ?array
    {
        if ($inspection->kind !== InspectionKind::Pickup) {
            return null;
        }
        $agreement = (new DocumentFacts($inspection->reservation))->agreement();

        return $agreement !== null && $agreement->isSigned() && $agreement->signed_via === 'online'
            && is_array($agreement->renter_signature) && $agreement->renter_signature !== []
            ? $agreement->renter_signature
            : null;
    }

    /**
     * Step 5: the renter signs; the staff name comes from the login.
     *
     * @param  list<list<array{0: float|int, 1: float|int}>>  $signature
     */
    public function finish(Inspection $inspection, array $signature, User $staff, bool $renterAbsent = false): void
    {
        $this->guardOpen($inspection);
        // Only a self-service drop-off may finish without the renter; a pickup always has them there.
        $renterAbsent = $renterAbsent && $inspection->kind === InspectionKind::Return;
        // Owner, Dec 10: a renter who signed the rental agreement online also acknowledged the pickup condition
        // report with that signature, so nobody has to check the car in with them.
        $signedVia = null;
        if ($signature === [] && ! $renterAbsent && ($online = $this->onlineAgreementSignature($inspection)) !== null) {
            [$signature, $signedVia] = [$online, 'agreement_online'];
        }
        if ($signature === [] && ! $renterAbsent) {
            throw ValidationException::withMessages(['signature' => 'Ask the renter to sign.']);
        }
        if ($inspection->step < 5 || $inspection->odometer === null || $inspection->fuel === null || $inspection->vehicle_id === null) {
            throw ValidationException::withMessages(['signature' => 'Finish the earlier steps first.']);
        }

        DB::transaction(function () use ($inspection, $signature, $staff, $renterAbsent, $signedVia) {
            $inspection->update([
                'renter_signature' => $renterAbsent ? null : $signature, 'renter_absent' => $renterAbsent, 'renter_signed_via' => $signedVia,
                'staff_id' => $staff->id, 'status' => InspectionStatus::Completed, 'completed_at' => now(),
            ]);
            $vehicle = $inspection->vehicle;
            $reservation = $inspection->reservation;

            if ($inspection->kind === InspectionKind::Pickup) {
                $reservation->update(['status' => ReservationStatus::CheckedOut, 'vehicle_id' => $vehicle?->id]);
                $vehicle?->update(['status' => VehicleStatus::Rented, 'odometer' => max((int) $vehicle->odometer, (int) $inspection->odometer)]);
            } else {
                $reservation->update(['status' => ReservationStatus::Returned]);
                $this->deposits->scheduleRelease($reservation, now());
                $vehicle?->update(['status' => VehicleStatus::Cleaning, 'odometer' => max((int) $vehicle->odometer, (int) $inspection->odometer)]);
            }
            activity()->performedOn($reservation)->causedBy($staff)->log($inspection->kind->label().' inspection finished');
        });

        // The agreement was signed before a car was given: issue a new version of its PDF that names the car.
        $agreement = $inspection->kind === InspectionKind::Pickup ? (new DocumentFacts($inspection->reservation->fresh() ?? $inspection->reservation))->agreement() : null;
        if ($agreement !== null && $agreement->isSigned()) {
            app(Documents::class)->issue(DocumentKind::Agreement, $inspection->reservation->fresh() ?? $inspection->reservation, $agreement, $staff);
            activity()->performedOn($inspection->reservation)->causedBy($staff)->log('Agreement PDF updated with the car: '.$inspection->vehicle?->label());
        }
    }

    public function storePhoto(Inspection $inspection, string $kind, UploadedFile $file, ?InspectionDamage $damage = null): InspectionPhoto
    {
        try {
            $bytes = $this->webp->toWebp((string) $file->getRealPath(), self::MAX_EDGE);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$kind === 'dashboard' ? 'dashboardPhoto' : 'damagePhoto' => WebpImageStore::MESSAGE]);
        }
        $size = getimagesizefromstring($bytes) ?: [0, 0];
        $path = 'reservations/'.$inspection->reservation_id.'/'.Str::random(40).'.webp';
        Storage::disk(self::DISK)->put($path, $bytes);
        @unlink((string) $file->getRealPath());

        return $inspection->photos()->create([
            'inspection_damage_id' => $damage?->id,
            'kind' => $kind,
            'path' => $path,
            'size' => strlen($bytes),
            'width' => (int) $size[0],
            'height' => (int) $size[1],
        ]);
    }

    public function deletePhoto(InspectionPhoto $photo): void
    {
        Storage::disk(self::DISK)->delete($photo->path);
        $photo->delete();
    }

    private function guardOpen(Inspection $inspection): void
    {
        if ($inspection->isDone()) {
            throw ValidationException::withMessages(['signature' => 'This inspection is finished and can’t be changed.']);
        }
    }
}
