<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use App\Models\User;

it('marks every filled-in setting approved by the Owner, so all 27 rules show approved', function () {
    $this->seed();
    $owner = User::role('Owner')->first();

    $this->artisan('demo:approve-all')
        ->expectsOutputToContain('27 of 27 rules approved')
        ->assertSuccessful()
        ->execute();

    $policy = app(Policy::class);
    $policy->flush();
    expect($policy->approvedRuleCount())->toBe(count(PolicyCatalog::rules()))
        ->and(Setting::whereNotNull('value')->where('status', '!=', SettingStatus::Approved->value)->count())->toBe(0)
        ->and(Setting::where('status', SettingStatus::Approved->value)->whereNull('approved_by')->count())->toBe(0)
        ->and(Setting::firstWhere('key', 'money.sales_tax_bps')->approved_by)->toBe($owner->id);
});

it('leaves an empty setting as not configured instead of inventing a value', function () {
    $this->seed();
    Setting::where('key', 'business.whatsapp')->update(['value' => null, 'status' => SettingStatus::NotConfigured->value]);

    $this->artisan('demo:approve-all')->assertSuccessful()->execute();

    $whatsapp = Setting::firstWhere('key', 'business.whatsapp');
    expect($whatsapp->value)->toBeNull()
        ->and($whatsapp->status)->toBe(SettingStatus::NotConfigured);
});

it('never runs in production', function () {
    $this->seed();
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:approve-all')->assertFailed()->execute();

    expect(app(Policy::class)->approvedRuleCount())->toBeLessThan(count(PolicyCatalog::rules()));
});
