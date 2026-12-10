<?php

namespace App\Domain\Inspections;

use App\Models\Inspection;
use App\Models\ReservationLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** "Add these charges" (Figma A07b): the ticked, priced lines become return lines on the booking, once each. */
final class ReturnCharges
{
    public function __construct(private readonly ReturnCompare $compare) {}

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
            foreach ($lines as $line) {
                $row = ReservationLine::query()->firstOrCreate(
                    ['inspection_id' => $return->id, 'source_key' => $line->key],
                    ['reservation_id' => $return->reservation_id, 'kind' => $line->kind, 'stage' => 'return', 'label' => $line->label,
                        'quantity' => $line->quantity, 'amount_cents' => (int) $line->amountCents, 'created_by' => $by->id],
                );
                $added += $row->wasRecentlyCreated ? 1 : 0;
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
