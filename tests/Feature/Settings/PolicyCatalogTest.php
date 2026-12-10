<?php

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingGroup;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingType;
use App\Models\Setting;

it('defines exactly the 27 client policies from Notion page G, in order', function () {
    $titles = collect(PolicyCatalog::rules())->map->title->all();

    expect(array_keys($titles))->toBe(range(1, 27));
    expect($titles)->toBe([
        1 => 'Minimum driver age',
        2 => 'Under-25 rules',
        3 => 'Insurance wording',
        4 => 'Deposit per class',
        5 => 'When the hold is placed',
        6 => 'Long rentals and the hold',
        7 => 'Deposit release timing',
        8 => 'Mileage allowance',
        9 => 'Fuel and refuel charge',
        10 => 'Cancellation and refunds',
        11 => 'Late return',
        12 => 'Damage and cleaning',
        13 => 'Prohibited uses',
        14 => 'Add-on prices',
        15 => 'Delivery and collection',
        16 => 'Pickup and return hours',
        17 => 'Rental length',
        18 => 'Turnaround buffer',
        19 => 'Payment options',
        20 => 'Additional drivers',
        21 => 'License photo retention',
        22 => 'License check',
        23 => 'Driver approval timing',
        24 => 'Refund if a driver is rejected',
        25 => 'Signing the agreement',
        26 => 'Text messages (SMS)',
        27 => 'Taxes and surcharges',
    ]);
});

it('gives every rule a plain question, help text, a what-changes note and at least one field', function () {
    foreach (PolicyCatalog::rules() as $rule) {
        expect($rule->question)->toEndWith('?')
            ->and($rule->help)->not->toBeEmpty()
            ->and($rule->whatChanges)->not->toBeEmpty()
            ->and($rule->fields)->not->toBeEmpty()
            ->and($rule->group)->toBeInstanceOf(SettingGroup::class);
    }
});

it('uses unique setting keys everywhere', function () {
    $keys = collect(PolicyCatalog::allFields())->map->key;

    expect($keys->duplicates())->toBeEmpty();
});

it('never invents prices: money values start empty unless they are on the paper form', function () {
    // On the paper form, or decided by the owner on Dec 9 ($250 deposit).
    $fromPaperForm = ['money.fl_rental_surcharge_cents_per_day', 'money.deposit_default_cents'];

    foreach (PolicyCatalog::allFields() as $field) {
        if ($field->type !== SettingType::Money || in_array($field->key, $fromPaperForm, true)) {
            continue;
        }
        expect($field->default)->toBeNull("{$field->key} must start empty");
    }

    expect(PolicyCatalog::field('money.fl_rental_surcharge_cents_per_day')->default)->toBe(200);
});

it('seeds every field, with all 27 rules waiting for the owner', function () {
    seedSettings();

    expect(Setting::count())->toBe(count(PolicyCatalog::allFields()));

    $policyRows = Setting::whereNotNull('policy_number')->get();
    expect($policyRows->pluck('policy_number')->unique()->sort()->values()->all())->toBe(range(1, 27));
    expect($policyRows->where('status', SettingStatus::Approved))->toBeEmpty();

    // Empty values are "Not configured", filled ones "Needs client approval".
    expect(Setting::firstWhere('key', 'drivers.min_age')->status)->toBe(SettingStatus::NeedsClientApproval);
    expect(Setting::firstWhere('key', 'money.cleaning_fee_cents')->status)->toBe(SettingStatus::NotConfigured);
});

it('seeds the values already written down (paper form, spec, Dec 9 decisions)', function () {
    seedSettings();

    expect(Setting::firstWhere('key', 'drivers.min_age')->value)->toBe(21)
        ->and(Setting::firstWhere('key', 'trip.min_days')->value)->toBe(1)
        ->and(Setting::firstWhere('key', 'trip.max_days')->value)->toBe(30)
        ->and(Setting::firstWhere('key', 'money.deposit_timing')->value)->toBe('at_pickup')
        ->and(Setting::firstWhere('key', 'money.cash_enabled')->value)->toBeFalse()
        ->and(Setting::firstWhere('key', 'messages.sms_enabled')->value)->toBeFalse()
        ->and(Setting::firstWhere('key', 'delivery.places')->value)->toBe(['office', 'vps', 'ecp', 'dts', 'custom'])
        ->and(Setting::firstWhere('key', 'booking.hold_minutes')->value)->toBe(15);
});

it('seeds business details from the build hub and leaves the legal name open', function () {
    seedSettings();

    expect(Setting::firstWhere('key', 'business.name')->value)->toBe('Destin Rent A Car')
        ->and(Setting::firstWhere('key', 'business.address_line1')->value)->toBe('80 Seascape Dr')
        ->and(Setting::firstWhere('key', 'business.city')->value)->toBe('Miramar Beach')
        ->and(Setting::firstWhere('key', 'business.zip')->value)->toBe('32550')
        ->and(Setting::firstWhere('key', 'business.phone')->value)->toBe('(850) 629-9209')
        ->and(Setting::firstWhere('key', 'numbering.booking_prefix')->value)->toBe('DRC-')
        ->and(Setting::firstWhere('key', 'numbering.agreement_prefix')->value)->toBe('RA-');

    $legal = Setting::firstWhere('key', 'business.legal_name');
    expect($legal->value)->toBeNull()->and($legal->status)->toBe(SettingStatus::NotConfigured);
});

it('never overwrites values when the seeder runs again', function () {
    seedSettings();
    Setting::where('key', 'drivers.min_age')->update(['value' => json_encode(25)]);

    seedSettings();

    expect(Setting::firstWhere('key', 'drivers.min_age')->value)->toBe(25);
});

it('prints the Miramar Beach address from the website on agreements and invoices, never the old paper address', function () {
    seedSettings();

    $help = collect(PolicyCatalog::businessFields())->firstWhere('key', 'business.legal_name')->help;

    expect(app(BusinessIdentity::class)->addressLines())->toBe(['80 Seascape Dr', 'Miramar Beach, FL 32550'])
        ->and($help)->not->toContain('Beal Pkwy')->not->toContain('Fort Walton Beach')->toContain('Miramar Beach');
});

it('starts with the owner\'s Dec 9 decisions: 7% tax, $250 deposit, renew long-trip holds, no tax on damage', function () {
    seedSettings();
    $policy = app(Policy::class);

    expect($policy->get('money.sales_tax_bps'))->toBe(700)
        ->and($policy->get('money.deposit_default_cents'))->toBe(25000)
        ->and($policy->get('money.long_rental_deposit'))->toBe('reauthorize')
        ->and($policy->get('money.return_charges_taxed'))->toBe(['fuel', 'mileage', 'cleaning', 'late_return']);
});
