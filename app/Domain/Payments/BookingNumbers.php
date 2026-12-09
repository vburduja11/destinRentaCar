<?php

namespace App\Domain\Payments;

use App\Domain\Settings\Policy;
use Illuminate\Support\Facades\DB;

/** Booking numbers: the rule's prefix plus a counter from 10001 (DRC-10001). Gaps are fine; repeats never. */
final class BookingNumbers
{
    public const FIRST = 10001;

    public function __construct(private readonly Policy $policy) {}

    public function next(): string
    {
        $number = DB::transaction(function () {
            DB::table('sequences')->insertOrIgnore(['name' => 'booking', 'next' => self::FIRST, 'created_at' => now(), 'updated_at' => now()]);
            $next = (int) DB::table('sequences')->where('name', 'booking')->lockForUpdate()->value('next');
            DB::table('sequences')->where('name', 'booking')->update(['next' => $next + 1, 'updated_at' => now()]);

            return $next;
        });

        $prefix = $this->policy->get('numbering.booking_prefix');

        return (is_string($prefix) ? $prefix : '').$number;
    }
}
