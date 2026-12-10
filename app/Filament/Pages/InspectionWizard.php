<?php

namespace App\Filament\Pages;

use App\Domain\Agreements\AgreementSigning;
use App\Domain\Fleet\CarReady;
use App\Domain\Fleet\UnitAssignment;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\LocalTime;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Figma A07 "iPad · Inspection" (388:2714): Car & miles → Quick check → Damage → Condition → Sign. */
class InspectionWizard extends Page
{
    use WithFileUploads;

    protected static ?string $slug = 'inspections/{inspection}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.inspections.wizard';

    #[Locked]
    public int $inspectionId;

    public int $step = 1;

    public ?int $vehicleId = null;

    public string $odometer = '';

    public string $fuel = '';

    public ?TemporaryUploadedFile $dashboardPhoto = null;

    /** @var array<string, string> */
    public array $checks = [];

    public bool $somethingWrong = false;

    public string $checkNote = '';

    public string $damageSide = '';

    public ?float $damageX = null;

    public ?float $damageY = null;

    public string $damageKind = '';

    public string $damagePart = '';

    public string $damageNote = '';

    public string $damageCost = '';

    public ?TemporaryUploadedFile $damagePhoto = null;

    /** @var array<string, array{rating: string, cost: string, note: string}> */
    public array $areas = [];

    public string $cleanliness = 'good';

    /** @var list<list<array{0: float|int, 1: float|int}>> */
    public array $signature = [];

    /** Return only: an airport self-service drop-off has nobody to sign. */
    public bool $renterAbsent = false;

    public static function canAccess(): bool
    {
        return Auth::user()?->can('inspections.view') ?? false;
    }

    public function mount(int|string $inspection): void
    {
        $model = Inspection::query()->findOrFail((int) $inspection);
        $this->inspectionId = $model->id;
        if ($model->isDone()) {
            $this->redirect($model->kind === InspectionKind::Return ? ReturnCompare::getUrl(['inspection' => $model->id]) : InspectionsList::getUrl());

            return;
        }
        $this->fillFrom($model);
    }

    private function fillFrom(Inspection $model): void
    {
        $this->step = $model->step;
        $this->vehicleId = $model->vehicle_id ?? $model->reservation->vehicle_id;
        $this->odometer = $model->odometer !== null ? number_format($model->odometer) : '';
        $this->fuel = $model->fuel?->label() ?? '';
        $this->checks = collect(InspectionChecklist::checks())->map(fn ($_, string $k) => $model->checks[$k] ?? 'ok')->all();
        $this->somethingWrong = in_array('issue', $this->checks, true);
        $this->checkNote = (string) $model->check_note;
        $this->areas = collect(InspectionChecklist::areas())->map(fn ($_, string $k) => [
            'rating' => $model->conditions[$k]['rating'] ?? 'good',
            'cost' => isset($model->conditions[$k]['cost_cents']) ? number_format($model->conditions[$k]['cost_cents'] / 100, 2, '.', '') : '',
            'note' => (string) ($model->conditions[$k]['note'] ?? ''),
        ])->all();
        $this->cleanliness = $model->cleanliness ?? 'good';
    }

    public function inspection(): Inspection
    {
        return Inspection::query()->with(['reservation.customer', 'reservation.vehicleClass', 'vehicle', 'damages.photos', 'photos'])->findOrFail($this->inspectionId);
    }

    public function getTitle(): string
    {
        $i = $this->inspection();

        return $i->kind->label().' inspection'.($i->vehicle ? ' · '.$i->vehicle->label() : '');
    }

    public function getSubheading(): HtmlString
    {
        $r = $this->inspection()->reservation;

        return new HtmlString(collect(['<a href="'.e(ReservationWorkspace::getUrl(['number' => $r->number])).'" class="font-medium text-ink underline decoration-border-strong underline-offset-4 hover:decoration-ink">#'.e($r->number).'</a>', e((string) $r->customer?->name), e((string) $r->vehicleClass?->displayName())])->filter()->implode(' · '));
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function savedLine(): string
    {
        return 'Saved '.LocalTime::format($this->inspection()->updated_at, 'g:i A').' · you can resume';
    }

    /** @return Collection<int, Vehicle> */
    public function cars(): Collection
    {
        $r = $this->inspection()->reservation;
        $unusable = [VehicleStatus::Maintenance, VehicleStatus::OutOfService, VehicleStatus::Retired];
        $own = Vehicle::query()->with('vehicleClass')->where('vehicle_class_id', $r->vehicle_class_id)
            ->where(fn ($q) => $q->where('status', VehicleStatus::Available)
                ->orWhere(fn ($q) => $q->whereIn('id', array_filter([$this->vehicleId, $r->vehicle_id]))->whereNotIn('status', $unusable)))
            ->orderBy('unit_number')->get();
        if ($r->vehicle !== null && $r->vehicle->vehicle_class_id !== $r->vehicle_class_id) {
            $own->push($r->vehicle);   // a similar car already given from the calendar
        }
        if ($own->isNotEmpty() || $this->inspection()->kind !== InspectionKind::Pickup) {
            return $own;
        }

        // None of the booked class ready: offer similar cars (price stays as booked).
        return Vehicle::query()->with('vehicleClass')->where('status', VehicleStatus::Available)->orderBy('unit_number')->get()
            ->filter(fn (Vehicle $v) => UnitAssignment::similar($r->vehicleClass, $v->vehicleClass))
            ->filter(fn (Vehicle $v) => app(AvailabilityService::class)
                ->availableUnits($v->vehicleClass, $r->pickup_at, $r->return_at, ignoreReservationId: $r->id) > 0)->values();
    }

    /**
     * When no car can be offered: which cars of the booked class are still out, and on which booking.
     *
     * @return Collection<int, Reservation>
     */
    public function carsOut(): Collection
    {
        $r = $this->inspection()->reservation;

        return Reservation::query()->with('vehicle')->where('vehicle_class_id', $r->vehicle_class_id)->whereKeyNot($r->id)
            ->where('status', ReservationStatus::CheckedOut)->whereNotNull('vehicle_id')->orderBy('return_at')->get();
    }

    /** @return Collection<int, Vehicle> cars of the booked class still being cleaned (one tap from Ready) */
    public function carsCleaning(): Collection
    {
        return Vehicle::query()->with('vehicleClass')->where('vehicle_class_id', $this->inspection()->reservation->vehicle_class_id)
            ->where('status', VehicleStatus::Cleaning)->orderBy('unit_number')->get();
    }

    public function markReady(int $vehicleId): void
    {
        $car = Vehicle::query()->findOrFail($vehicleId);
        try {
            app(CarReady::class)->mark($car, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not marked ready')->body((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title($car->label().' is ready')->send();
    }

    public function goTo(int $step): void
    {
        if ($step >= 1 && $step <= $this->inspection()->step) {
            $this->step = $step;
            $this->resetErrorBag();
        }
    }

    public function saveCarAndMiles(Inspections $inspections): void
    {
        $miles = preg_replace('/[^\d]/', '', $this->odometer);
        $this->odometer = $miles === null ? '' : $miles;
        $hasPhoto = $this->inspection()->photos->contains('kind', 'dashboard');
        $this->validate([
            'vehicleId' => ['required', 'integer'],
            'odometer' => ['required', 'digits_between:1,7'],
            'fuel' => ['required', 'in:E,1/4,1/2,3/4,F'],
            'dashboardPhoto' => [$hasPhoto ? 'nullable' : 'required', 'file', 'max:15360'],
        ], [
            'vehicleId.required' => 'Pick the car.',
            'odometer.required' => 'Type the miles from the dashboard.',
            'fuel.required' => 'Tap the fuel level.',
            'dashboardPhoto.required' => 'Take a photo of the dashboard. It is the proof of the miles and fuel.',
        ]);

        $this->run(fn () => $inspections->saveCarAndMiles($this->inspection(), (int) $this->vehicleId, (int) $this->odometer, Fuel::fromLabel($this->fuel) ?? Fuel::Full, $this->dashboardPhoto));
        $this->odometer = number_format((int) $this->odometer);
        $this->dashboardPhoto = null;
        $this->advance(2);
    }

    public function allGood(Inspections $inspections): void
    {
        $this->checks = array_map(fn () => 'ok', InspectionChecklist::checks());
        $this->somethingWrong = false;
        $this->checkNote = '';
        $this->saveQuickCheck($inspections);
    }

    public function saveQuickCheck(Inspections $inspections): void
    {
        $this->run(fn () => $inspections->saveQuickCheck($this->inspection(), $this->checks, $this->checkNote));
        $this->advance(3);
    }

    public function addDamage(Inspections $inspections): void
    {
        $this->validate([
            'damageSide' => ['required', 'in:'.implode(',', array_keys(InspectionChecklist::SIDES))],
            'damageX' => ['required', 'numeric', 'between:0,100'],
            'damageY' => ['required', 'numeric', 'between:0,100'],
            'damageKind' => ['required', 'in:'.implode(',', array_keys(InspectionChecklist::DAMAGE_KINDS))],
            'damagePart' => ['nullable', 'string', 'max:80'],
            'damageNote' => ['nullable', 'string', 'max:500'],
            'damageCost' => ['nullable', 'regex:/^\$?[\d,]{1,9}(\.\d{1,2})?$/'],
            'damagePhoto' => ['nullable', 'file', 'max:15360'],
        ], [
            'damageSide.required' => 'Tap the side of the car where the damage is.',
            'damageX.required' => 'Tap the spot on the drawing.',
            'damageKind.required' => 'Pick what kind of damage it is.',
            'damageCost.regex' => 'Type the cost in dollars, for example 180 or 180.00.',
        ]);

        $this->run(fn () => $inspections->addDamage($this->inspection(), $this->damageSide, (float) $this->damageX, (float) $this->damageY,
            $this->damageKind, $this->damagePart, $this->damageNote, Money::parse($this->damageCost), $this->damagePhoto ? [$this->damagePhoto] : []));
        $this->reset(['damageSide', 'damageX', 'damageY', 'damageKind', 'damagePart', 'damageNote', 'damageCost', 'damagePhoto']);
        $this->dispatch('damage-added');
    }

    public function removeDamage(int $id, Inspections $inspections): void
    {
        $this->run(fn () => $inspections->removeDamage($this->inspection(), $id));
    }

    public function saveDamage(Inspections $inspections): void
    {
        $this->run(fn () => $inspections->damageDone($this->inspection()));
        $this->advance(4);
    }

    public function saveCondition(Inspections $inspections): void
    {
        $this->validate([
            'areas.*.rating' => ['required', 'in:good,fair,poor'],
            'areas.*.cost' => ['nullable', 'regex:/^\$?[\d,]{1,9}(\.\d{1,2})?$/'],
            'areas.*.note' => ['nullable', 'string', 'max:300'],
            'cleanliness' => ['required', 'in:good,fair,poor'],
        ], ['areas.*.cost.regex' => 'Type the cost in dollars, for example 25 or 25.00.']);

        $areas = collect($this->areas)->map(fn (array $a) => ['rating' => $a['rating'], 'cost_cents' => Money::parse($a['cost']), 'note' => $a['note']])->all();
        $this->run(fn () => $inspections->saveCondition($this->inspection(), $areas, $this->cleanliness));
        $this->advance(5);
    }

    public function finish(Inspections $inspections): void
    {
        $inspection = $this->inspection();
        $absent = $this->renterAbsent && $inspection->kind === InspectionKind::Return;
        // Signed online with the agreement: the domain takes that signature, nothing to draw here.
        $signedOnline = $inspections->onlineAgreementSignature($inspection) !== null;
        if (! $absent && ! $signedOnline) {
            $this->validate(['signature' => ['required', 'array', AgreementSigning::signatureRule()]], ['signature.required' => 'The renter signs in the box.']);
        }
        $staff = Auth::user();
        abort_unless($staff instanceof User, 403);

        $this->run(fn () => $inspections->finish($inspection, $absent || $signedOnline ? [] : $this->signature, $staff, $absent));
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        Notification::make()->success()->title($inspection->kind->label().' inspection done')
            ->body($inspection->kind === InspectionKind::Pickup ? 'The car is out. Hand over the keys.' : 'Check the return compare and add any charges.')->send();
        $this->redirect($inspection->kind === InspectionKind::Return ? ReturnCompare::getUrl(['inspection' => $inspection->id]) : InspectionsList::getUrl());
    }

    /** Runs a domain step and shows its validation messages on the form. */
    private function run(callable $step): void
    {
        try {
            $step();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }
            throw $e;
        }
    }

    private function advance(int $to): void
    {
        $this->step = $to;
        $this->resetErrorBag();
    }

    public function isReturn(): bool
    {
        return $this->inspection()->kind === InspectionKind::Return;
    }

    /** current | done | later, for the step pills. */
    public function statusOf(int $n): string
    {
        return $n === $this->step ? 'current' : ($n < $this->inspection()->step ? 'done' : 'later');
    }
}
