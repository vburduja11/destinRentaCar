<?php

use App\Models\EmailLog;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\StripeEvent;
use Illuminate\Support\Facades\DB;

/* Notion I8 retention: webhooks 90 days, email logs 1 year, activity log 2 years, expired holds 1 day. Bookings and money are kept. */

it('prunes old system records and keeps the business records', function () {
    paymentsWorld($this);
    $old = fn (int $days) => now()->subDays($days);
    StripeEvent::create(['stripe_id' => 'evt_old', 'type' => 'x', 'payload' => [], 'created_at' => $old(91)]);
    StripeEvent::create(['stripe_id' => 'evt_new', 'type' => 'x', 'payload' => [], 'created_at' => $old(89)]);
    $e1 = EmailLog::create(['kind' => 'c01', 'to' => 'a@example.com', 'subject' => 's', 'html' => 'x', 'dedupe_key' => 'old', 'status' => 'sent']);
    $e1->forceFill(['created_at' => $old(366)])->save();
    EmailLog::create(['kind' => 'c01', 'to' => 'a@example.com', 'subject' => 's', 'html' => 'x', 'dedupe_key' => 'new', 'status' => 'sent']);
    DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'old', 'created_at' => $old(731), 'updated_at' => $old(731)]);
    DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'new', 'created_at' => $old(10), 'updated_at' => $old(10)]);
    $hold = holdFor($this);
    $hold->forceFill(['expires_at' => $old(2), 'created_at' => $old(2)])->save();
    $kept = Reservation::factory()->create(['created_at' => $old(2000)]);

    $this->artisan('data:prune')->assertSuccessful();

    expect(StripeEvent::pluck('stripe_id')->all())->toBe(['evt_new'])
        ->and(EmailLog::pluck('dedupe_key')->all())->toBe(['new'])
        ->and(DB::table('activity_log')->pluck('description')->all())->toContain('new')->not->toContain('old')
        ->and(ReservationHold::whereKey($hold->id)->exists())->toBeFalse()
        ->and(Reservation::whereKey($kept->id)->exists())->toBeTrue();
});
