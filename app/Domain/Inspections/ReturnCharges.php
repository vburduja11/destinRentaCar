<?php

namespace App\Domain\Inspections;

use App\Domain\Settings\Policy;
use App\Models\Inspection;
use App\Models\ReservationLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Add these charges" (Figma A07b): the ticked, priced lines become return lines on the booking, once each,
 * plus one sales tax line on the kinds rule 27 taxes (refuel, miles, cleaning, late return; not damage).
 */
final class ReturnCharges
{
    public function __construct(private readonly ReturnCompare $compare, private readonly Policy $policy) {}

    /** Rule 27 sales tax in basis points (700 = 7%), or null while not set. */
    public function taxRate(): ?int
    {
        $bps = $this->policy->get('money.sales_tax_bps');

        return is_int($bps) && $bps > 0 ? $bps : null;
    }

    /** @return list<string> */
    public function taxedKinds(): array
    {
        $kinds = $this->policy->get('money.return_charges_taxed');

        return is_array($kinds) ? array_values(array_map('strval', $kinds)) : [];
    }

    /**
     * Tax on the taxed kinds, rounded half up to the cent once over their total.
     *
     * @param  iterable<array{0: string, 1: int}>  $lines  [kind, cents]
     */
    public function taxOn(iterable $lines): int
    {
        $rate = $this->taxRate();
        if ($rate === null) {
            return 0;
        }
        $base = 0;
        foreach ($lines as [$kind, $cents]) {
            $base += in_array($kind, $this->taxedKinds(), true) ? $cents : 0;
        }

        return (int) round($base * $rate / 10000, 0, PHP_ROUND_HALF_UP);
    }

    /** "Sales tax 7%" */
    public function taxLabel(): string
    {
        return 'Sales tax '.rtrim(rtrim(number_format((int) $this->taxRate() / 100, 2), '0'), '.').'%';
    }

    /**
     * @param  list<string>  $keys
     * @return int lines added
     */
    public function add(Inspection $return, array $keys, User $by): int
    {
        $lines = collect($this->compare->for($return)->charges)
            ->filter(fn (ChargeLine $l) => in_array($l->key, $keys, true) && $l->priced());

        return DB::transaction(function () use ($return, $lines, $by) {
            $added = 0;
            $taxable = [];
            foreach ($lines as $line) {
                $row = ReservationLine::query()->firstOrCreate(
                    ['inspection_id' => $return->id, 'source_key' => $line->key],
                    ['reservation_id' => $return->reservation_id, 'kind' => $line->kind, 'stage' => 'return', 'label' => $line->label,
                        'quantity' => $line->quantity, 'amount_cents' => (int) $line->amountCents, 'created_by' => $by->id],
                );
                $added += $row->wasRecentlyCreated ? 1 : 0;
                $taxable[] = [$row->kind, $row->amount_cents];
            }
            $tax = $this->taxOn($taxable);
            if ($tax > 0) {
                ReservationLine::query()->firstOrCreate(
                    ['inspection_id' => $return->id, 'source_key' => 'tax'],
                    ['reservation_id' => $return->reservation_id, 'kind' => 'tax', 'stage' => 'return', 'label' => $this->taxLabel(),
                        'quantity' => 1, 'amount_cents' => $tax, 'created_by' => $by->id],
                );
            }
            if ($added > 0) {
                activity()->performedOn($return->reservation)->causedBy($by)->log($added.' return '.str('charge')->plural($added).' added');
            }

            return $added;
        });
    }

    public function alreadyAdded(Inspection $return): bool
    {
        return ReservationLine::query()->where('inspection_id', $return->id)->exists();
    }
}
