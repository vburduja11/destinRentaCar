<?php

namespace App\Domain\Documents;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Delivery\LocationType;
use App\Domain\Deposits\DepositPlanner;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Deposits\RefundStatus;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Settings\Policy;
use App\Models\Agreement;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationLine;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Collection;

/** What every document says about a booking, worked out once so all PDFs agree with the admin and the site. */
final class DocumentFacts
{
    public function __construct(public readonly Reservation $r) {}

    public function digits(): string
    {
        return (string) preg_replace('/^DRC-/', '', (string) $this->r->number);
    }

    public function car(): string
    {
        $v = $this->r->vehicle;
        // A similar car given from another class: name the car the renter actually drives.
        $class = $v !== null && $v->vehicle_class_id !== $this->r->vehicle_class_id ? $v->vehicleClass : $this->r->vehicleClass;

        return $class->displayName().($v ? ' · '.$v->unit_number : '');
    }

    public function dates(): string
    {
        return LocalTime::format($this->r->pickup_at, 'M j, g:i A').' → '.LocalTime::format($this->r->return_at, 'M j, g:i A').' · '.$this->r->days.' '.str('day')->plural($this->r->days);
    }

    public function place(?Location $location, ?string $address): string
    {
        if ($address !== null) {
            return 'Custom location · '.$address;
        }
        if ($location === null) {
            return '—';
        }

        return $location->type === LocationType::Office ? 'Our office · '.$location->siteSubtitle() : $location->siteTitle();
    }

    public function pickupPlace(): string
    {
        return $this->place($this->r->pickupLocation, $this->r->pickup_address);
    }

    public function returnPlace(): string
    {
        return $this->place($this->r->returnLocation, $this->r->return_address);
    }

    /** @return list<array{label: string, detail: string, amount: int}> the trip as priced (quote lines, tax shown on its own) */
    public function lines(): array
    {
        $days = (int) $this->r->days;
        $out = [];
        foreach ((array) ($this->r->quote['lines'] ?? []) as $line) {
            if (! is_array($line) || ($line['kind'] ?? '') === 'tax') {
                continue;
            }
            $qty = (int) ($line['quantity'] ?? 1);
            $unit = (int) ($line['unit_cents'] ?? 0);
            $out[] = [
                'label' => (string) $line['label'],
                'detail' => $qty > 1 && $unit > 0 ? ($qty === $days ? $qty.' '.str('day')->plural($qty) : (string) $qty).' × '.Money::format($unit) : '',
                'amount' => (int) $line['amount_cents'],
            ];
        }

        return $out;
    }

    /** "7%" from the quote's tax line, so the PDF says what the booking was charged. */
    public function taxRate(): string
    {
        foreach ((array) ($this->r->quote['lines'] ?? []) as $line) {
            if (is_array($line) && ($line['kind'] ?? '') === 'tax' && preg_match('/([\d.]+%)/', (string) $line['label'], $m)) {
                return $m[1].' on taxable items';
            }
        }

        return 'On taxable items';
    }

    public function subtotal(): int
    {
        return (int) ($this->r->quote['subtotal_cents'] ?? $this->r->total_cents);
    }

    public function tax(): int
    {
        return (int) ($this->r->quote['tax_cents'] ?? 0);
    }

    /** @return Collection<int, Payment> money in for the trip (not deposit holds), oldest first */
    public function payments(): Collection
    {
        return $this->r->payments()->where('status', PaymentStatus::Succeeded)->whereNotIn('purpose', ['deposit', 'deposit_kept', 'extra_charge'])->orderBy('id')->get()->toBase();
    }

    /** Paid for the trip, after refunds. */
    public function paid(): int
    {
        return $this->paidIn() - $this->refunded();
    }

    /** Paid for the trip, before refunds. */
    public function paidIn(): int
    {
        return (int) $this->payments()->sum('amount_cents');
    }

    public function refunded(): int
    {
        return (int) $this->r->refunds()->whereIn('status', [RefundStatus::Pending, RefundStatus::Succeeded])->sum('amount_cents');
    }

    public function balance(): int
    {
        return max(0, $this->r->balanceCents());
    }

    public static function card(?string $brand, ?string $last4): string
    {
        return $last4 ? ucfirst((string) $brand).' •• '.$last4 : 'Card';
    }

    public function cardLine(): string
    {
        $p = $this->payments()->first(fn (Payment $p) => $p->card_last4 !== null);

        return $p ? self::card($p->card_brand, $p->card_last4) : 'Card';
    }

    /** The hold placed for this trip, or what the deposit rule will place; null while the rule is unset. */
    public function depositAmount(): ?int
    {
        $deposit = $this->r->deposits()->where('status', '!=', DepositStatus::Replaced)->latest('attempt')->first();

        return $deposit !== null ? $deposit->amount_cents : app(DepositPlanner::class)->amountFor($this->r);
    }

    /** @return Collection<int, Driver> main driver first */
    public function drivers(): Collection
    {
        return $this->r->drivers()->orderByRaw("CASE WHEN reservation_drivers.role = 'main' THEN 0 ELSE 1 END")->get()->toBase();
    }

    public function agreement(): ?Agreement
    {
        return $this->r->agreements()->where('status', '!=', AgreementStatus::Voided)->latest('id')->first();
    }

    /** @return Collection<int, ReservationLine> charges added after the return inspection (no tax line) */
    public function returnLines(): Collection
    {
        return $this->r->lines()->where('stage', 'return')->where('kind', '!=', 'tax')->orderBy('id')->get()->toBase();
    }

    public function returnTax(): int
    {
        return (int) $this->r->lines()->where('stage', 'return')->where('kind', 'tax')->sum('amount_cents');
    }

    public function returnTaxLabel(): string
    {
        return (string) ($this->r->lines()->where('stage', 'return')->where('kind', 'tax')->value('label') ?? 'Sales tax');
    }

    /** Miles included for the whole trip (rule: mileage allowance), null while unset. */
    public function allowedMiles(): ?int
    {
        $policy = app(Policy::class);
        $miles = $policy->get('trip.mileage_allowance_miles');
        if (! is_int($miles)) {
            return null;
        }

        return $policy->get('trip.mileage_allowance_per') === 'trip' ? $miles : $miles * max(1, (int) $this->r->days);
    }

    public function policyValue(string $key): mixed
    {
        return app(Policy::class)->get($key);
    }

    public function inspection(InspectionKind $kind): ?Inspection
    {
        return $this->r->inspections()->where('kind', $kind)->where('status', InspectionStatus::Completed)->latest('id')->first();
    }

    /** A drawn signature (strokes on the 600 × 200 pad) as an <img> data URI dompdf can draw. */
    public static function signatureImage(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 200" width="600" height="200"><path d="'.e($path).'" fill="none" stroke="#0f1a1c" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * One side of the damage diagram with numbered marks drawn in, as a data URI.
     *
     * @param  iterable<InspectionDamage>  $damages
     * @param  list<int>  $newIds  marks found at return (drawn red)
     */
    public static function diagramImage(string $body, string $side, iterable $damages, array $newIds = []): string
    {
        $svg = (string) file_get_contents(resource_path("svg/damage/{$body}-{$side}.svg"));
        preg_match('/viewBox="([\d.\s-]+)"/', $svg, $m);
        [, , $w, $h] = array_map('floatval', preg_split('/\s+/', trim($m[1] ?? '0 0 300 130')) ?: [0, 0, 300, 130]);
        $marks = '';
        foreach ($damages as $d) {
            if ($d->side !== $side) {
                continue;
            }
            $x = round($d->x / 100 * $w, 1);
            $y = round($d->y / 100 * $h, 1);
            $fill = in_array($d->id, $newIds, true) ? '#b42318' : '#0f1a1c';
            $marks .= '<circle cx="'.$x.'" cy="'.$y.'" r="9" fill="'.$fill.'" stroke="#ffffff" stroke-width="2"/>'
                .'<text x="'.$x.'" y="'.($y + 3.5).'" font-size="10" font-family="Helvetica" font-weight="bold" fill="#ffffff" text-anchor="middle">'.$d->number.'</text>';
        }
        $svg = preg_replace('#</svg>\s*$#', $marks.'</svg>', $svg);
        if (! str_contains((string) $svg, ' width=')) {
            $svg = preg_replace('/<svg /', '<svg width="'.$w.'" height="'.$h.'" ', (string) $svg, 1);
        }

        return 'data:image/svg+xml;base64,'.base64_encode((string) $svg);
    }

    /** "0000…0000" style short form of a content hash for the footer. */
    public static function shortHash(?string $hash): ?string
    {
        return $hash ? substr($hash, 0, 4).'…'.substr($hash, -4) : null;
    }
}
