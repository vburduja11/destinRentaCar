<?php

namespace App\Console\Commands;

use App\Models\EmailLog;
use App\Models\ReservationHold;
use App\Models\StripeEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Daily (Notion I8 retention): old webhook payloads, email logs, activity log and expired holds. License photos: licenses:purge. */
class PruneData extends Command
{
    protected $signature = 'data:prune';

    protected $description = 'Delete system records past their retention period';

    public function handle(): int
    {
        $keep = (array) config('drc.retention');
        $before = fn (string $key) => now()->subDays(max(1, (int) ($keep[$key] ?? 365)));

        $counts = [
            'webhook events' => StripeEvent::query()->where('created_at', '<', $before('stripe_events'))->delete(),
            'email logs' => EmailLog::query()->where('created_at', '<', $before('email_logs'))->delete(),
            'activity entries' => DB::table('activity_log')->where('created_at', '<', $before('activity_log'))->delete(),
            // SEO phase 2: Web Vitals samples after 90 days, page counts after 400 days.
            'web vitals' => DB::table('web_vitals')->where('day', '<', now()->subDays(90)->toDateString())->delete(),
            'page counts' => DB::table('page_views')->where('day', '<', now()->subDays(400)->toDateString())->delete(),
            // Never-booked holds only: a hold that became a booking, or has a payment, stays with it.
            'expired holds' => ReservationHold::query()->whereNull('converted_at')->where('expires_at', '<', $before('expired_holds'))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('payments')->whereColumn('payments.reservation_hold_id', 'reservation_holds.id'))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('reservations')->whereColumn('reservations.reservation_hold_id', 'reservation_holds.id'))
                ->delete(),
        ];
        $this->info(collect($counts)->map(fn ($n, $what) => $n.' '.$what)->join(', ').' removed');

        return self::SUCCESS;
    }
}
