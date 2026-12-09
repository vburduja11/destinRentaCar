<?php

// Rule 1 effect test: changing the setting changes who can drive.

use App\Domain\Drivers\MinimumAge;
use App\Domain\Settings\Actions\SaveRule;
use Illuminate\Support\Carbon;

beforeEach(fn () => seedSettings());

it('blocks a 20-year-old with the default minimum of 21', function () {
    $pickup = Carbon::parse('2027-06-11 10:00', 'America/Chicago');

    expect(app(MinimumAge::class)->check(Carbon::parse('2007-06-12'), $pickup))
        ->toBe('Main driver must be 21 or older');
});

it('allows a driver who turns 21 on the pickup day', function () {
    $pickup = Carbon::parse('2027-06-11 10:00', 'America/Chicago');

    expect(app(MinimumAge::class)->check(Carbon::parse('2006-06-11'), $pickup))->toBeNull();
});

it('uses the Central Time pickup date, not the UTC date', function () {
    // 11:30 PM Jun 10 in Chicago is already Jun 11 in UTC. Birthday is Jun 11.
    $pickup = Carbon::parse('2027-06-10 23:30', 'America/Chicago')->utc();

    expect(app(MinimumAge::class)->check(Carbon::parse('2006-06-11'), $pickup))
        ->toBe('Main driver must be 21 or older');
});

it('blocks a 23-year-old once the owner raises the minimum to 25', function () {
    app(SaveRule::class)->handle(owner(), 1, ['drivers.min_age' => 25]);
    $pickup = Carbon::parse('2027-06-11 10:00', 'America/Chicago');

    expect(app(MinimumAge::class)->check(Carbon::parse('2004-01-01'), $pickup))
        ->toBe('Main driver must be 25 or older');
});
