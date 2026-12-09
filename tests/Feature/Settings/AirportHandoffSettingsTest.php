<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingType;

/* Spec section 15: airport self-service pickup and return. Undecided values are settings awaiting the owner. */

beforeEach(fn () => seedSettings());

it('keeps exactly 27 rules after adding the airport settings', function () {
    expect(PolicyCatalog::rules())->toHaveCount(27);
});

it('has a default parking spot and key spot for each airport under rule 15', function (string $airport) {
    foreach (["delivery.{$airport}_parking", "delivery.{$airport}_key_spot"] as $key) {
        expect(PolicyCatalog::ruleForKey($key)?->number)->toBe(15)
            ->and(PolicyCatalog::field($key)->type)->toBe(SettingType::Text)
            ->and(app(Policy::class)->get($key))->toBeNull()
            ->and(app(Policy::class)->status($key))->toBe(SettingStatus::NeedsClientApproval);
    }
})->with(['vps', 'ecp', 'dts']);

it('asks whether a custom address is self-service, without choosing for the owner', function () {
    $field = PolicyCatalog::field('delivery.custom_self_service');

    expect(PolicyCatalog::ruleForKey('delivery.custom_self_service')?->number)->toBe(15)
        ->and(array_keys($field->options))->toBe(['meet', 'self_service'])
        ->and(app(Policy::class)->get('delivery.custom_self_service'))->toBeNull()
        ->and(app(Policy::class)->status('delivery.custom_self_service'))->toBe(SettingStatus::NeedsClientApproval);
});

it('has its own deposit timing for airport pickups, with no counter option', function () {
    $field = PolicyCatalog::field('money.airport_deposit_timing');

    expect(PolicyCatalog::ruleForKey('money.airport_deposit_timing')?->number)->toBe(5)
        ->and($field->options)->toHaveKeys(['before_pickup', 'at_booking'])
        ->and($field->options)->not->toHaveKey('at_pickup')
        ->and(PolicyCatalog::field('money.deposit_timing')->options)->toHaveKeys(['at_pickup', 'before_pickup', 'at_booking'])
        ->and(app(Policy::class)->status('money.airport_deposit_timing'))->toBe(SettingStatus::NeedsClientApproval);
});

it('asks separately whether after-hours airport returns are allowed', function () {
    expect(PolicyCatalog::ruleForKey('trip.airport_after_hours_returns')?->number)->toBe(16)
        ->and(array_keys(PolicyCatalog::field('trip.airport_after_hours_returns')->options))->toBe(['not_allowed', 'allowed'])
        ->and(app(Policy::class)->status('trip.airport_after_hours_returns'))->toBe(SettingStatus::NeedsClientApproval);
});

it('never overwrites an answer the owner already gave when settings are synced again', function () {
    setPolicy('delivery.vps_parking', 'Economy lot, row C');
    seedSettings();

    expect(app(Policy::class)->get('delivery.vps_parking'))->toBe('Economy lot, row C');
});
