<?php

use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

it('stores times in UTC', function () {
    expect(config('app.timezone'))->toBe('UTC');
    expect(DB::selectOne('select @@session.time_zone as tz')->tz)->toBeIn(['+00:00', 'UTC']);

    $this->travelTo(Carbon::parse('2027-06-11 10:00', 'America/Chicago'));
    $user = User::factory()->create();

    $raw = DB::table('users')->where('id', $user->id)->value('created_at');
    expect($raw)->toBe('2027-06-11 15:00:00'); // 10:00 CDT = 15:00 UTC
});

it('shows times in America/Chicago', function () {
    expect(config('app.display_timezone'))->toBe('America/Chicago');

    $utc = Carbon::parse('2027-06-11 15:00:00', 'UTC');
    expect(LocalTime::format($utc, 'D M j, Y g:i A'))->toBe('Fri Jun 11, 2027 10:00 AM');
});

it('handles the spring-forward DST edge (2nd Sunday of March)', function () {
    // 2027-03-14: 2:00 AM CST jumps to 3:00 AM CDT. 07:59 UTC is 1:59 AM CST.
    $this->travelTo(Carbon::parse('2027-03-14 07:59:00', 'UTC'));
    expect(LocalTime::now()->format('H:i T'))->toBe('01:59 CST');

    $this->travelTo(Carbon::parse('2027-03-14 08:00:00', 'UTC'));
    expect(LocalTime::now()->format('H:i T'))->toBe('03:00 CDT');

    // A wall-clock time that does not exist (2:30 AM) never silently stores the wrong instant.
    $stored = LocalTime::toUtc('2027-03-14 03:30');
    expect($stored->timezone->getName())->toBe('UTC');
    expect($stored->format('Y-m-d H:i'))->toBe('2027-03-14 08:30');
});

it('handles the fall-back DST edge (1st Sunday of November)', function () {
    // 2027-11-07: 2:00 AM CDT falls back to 1:00 AM CST, so 1:30 AM happens twice.
    $this->travelTo(Carbon::parse('2027-11-07 06:30:00', 'UTC'));
    expect(LocalTime::now()->format('H:i T'))->toBe('01:30 CDT');

    $this->travelTo(Carbon::parse('2027-11-07 07:30:00', 'UTC'));
    expect(LocalTime::now()->format('H:i T'))->toBe('01:30 CST');

    // A rental from Sat 10:00 to Sun 10:00 across fall-back is 25 real hours.
    $out = LocalTime::toUtc('2027-11-06 10:00');
    $in = LocalTime::toUtc('2027-11-07 10:00');
    expect($out->diffInHours($in))->toEqual(25.0);
});
