<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use Database\Seeders\AirportHandoffSampleSeeder;

/* Sample answers for the airport handoff settings (rules 5, 15, 16) so the admin and later phases have data. */

beforeEach(fn () => seedSettings());

function policyValue(string $key): mixed
{
    app(Policy::class)->flush();

    return app(Policy::class)->get($key);
}

it('fills every airport handoff setting with sample data, still awaiting the owner', function () {
    (new AirportHandoffSampleSeeder)->run();

    expect(policyValue('delivery.vps_parking'))->toBe('Short-term lot, row C, spots 10–14')
        ->and(policyValue('delivery.ecp_parking'))->toBe('Short-term lot, row B, spots 20–24')
        ->and(policyValue('delivery.dts_parking'))->toBe('Main visitor lot by the terminal entrance')
        ->and(policyValue('delivery.custom_self_service'))->toBe('self_service')
        ->and(policyValue('delivery.custom_key_spot'))->toBe('Lockbox, code set per booking')
        ->and(policyValue('money.airport_deposit_timing'))->toBe('before_pickup')
        ->and(policyValue('money.airport_deposit_hours_before'))->toBe(24)
        ->and(policyValue('trip.airport_after_hours_returns'))->toBe('allowed');

    foreach (['vps', 'ecp', 'dts'] as $airport) {
        expect(policyValue("delivery.{$airport}_key_spot"))->toBe('Lockbox on the driver-side rear wheel, code set per booking')
            ->and(policyValue("delivery.{$airport}_dropoff"))->toBe('Same lot, keys back in the lockbox');
    }

    foreach (AirportHandoffSampleSeeder::values() as $key => $value) {
        expect(Setting::firstWhere('key', $key)->status)->toBe(SettingStatus::NeedsClientApproval);
    }
});

it('only fills keys that exist in the policy catalog', function () {
    foreach (array_keys(AirportHandoffSampleSeeder::values()) as $key) {
        expect(PolicyCatalog::field($key)->awaitingOwner)->toBeTrue();
    }
});

it('never overwrites an answer that is already saved', function () {
    setPolicy('delivery.vps_parking', 'Owner answer: economy lot');
    Setting::where('key', 'trip.airport_after_hours_returns')->update(['value' => json_encode('not_allowed'), 'status' => SettingStatus::Approved]);

    (new AirportHandoffSampleSeeder)->run();

    expect(policyValue('delivery.vps_parking'))->toBe('Owner answer: economy lot')
        ->and(policyValue('trip.airport_after_hours_returns'))->toBe('not_allowed')
        ->and(Setting::firstWhere('key', 'trip.airport_after_hours_returns')->status)->toBe(SettingStatus::Approved)
        ->and(policyValue('delivery.ecp_parking'))->toBe('Short-term lot, row B, spots 20–24');
});

it('does nothing in production', function () {
    app()->detectEnvironment(fn () => 'production');

    (new AirportHandoffSampleSeeder)->run();

    expect(policyValue('delivery.vps_parking'))->toBeNull();
});
