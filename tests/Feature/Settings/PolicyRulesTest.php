<?php

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\SaveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => seedSettings());

it('reads values through the Policy class', function () {
    expect(app(Policy::class)->get('drivers.min_age'))->toBe(21);
    expect(app(Policy::class)->get('money.deposit_default_cents'))->toBeNull();
    expect(app(Policy::class)->get('does.not_exist', 'fallback'))->toBe('fallback');
});

it('lets a manager save a draft, which waits for the owner', function () {
    $manager = manager();

    app(SaveRule::class)->handle($manager, 1, ['drivers.min_age' => 25]);

    expect(app(Policy::class)->get('drivers.min_age'))->toBe(25);
    $row = Setting::firstWhere('key', 'drivers.min_age');
    expect($row->status)->toBe(SettingStatus::NeedsClientApproval)
        ->and($row->updated_by)->toBe($manager->id);
});

it('keeps counter staff out of the rules', function () {
    app(SaveRule::class)->handle(counterStaff(), 1, ['drivers.min_age' => 25]);
})->throws(AuthorizationException::class);

it('lets only the owner approve', function () {
    app(ApproveRule::class)->handle(manager(), 1);
})->throws(AuthorizationException::class);

it('records who approved and when', function () {
    $owner = owner();
    $this->travelTo(now()->setDate(2027, 6, 10)->setTime(15, 0));

    app(ApproveRule::class)->handle($owner, 1);

    $row = Setting::firstWhere('key', 'drivers.min_age');
    expect($row->status)->toBe(SettingStatus::Approved)
        ->and($row->approved_by)->toBe($owner->id)
        ->and($row->approved_at->toDateTimeString())->toBe('2027-06-10 15:00:00');
    expect(app(Policy::class)->approvedRuleCount())->toBe(1);
});

it('refuses to approve a rule with empty required values', function () {
    app(ApproveRule::class)->handle(owner(), 4); // deposit amount is not configured
})->throws(ValidationException::class);

it('sends an approved rule back to the owner when its value changes', function () {
    app(ApproveRule::class)->handle(owner(), 1);

    app(SaveRule::class)->handle(manager(), 1, ['drivers.min_age' => 23]);

    expect(app(Policy::class)->ruleStatus(1))->toBe(SettingStatus::NeedsClientApproval);
});

it('keeps an approved rule approved when nothing changed', function () {
    $owner = owner();
    app(ApproveRule::class)->handle($owner, 1);

    app(SaveRule::class)->handle($owner, 1, ['drivers.min_age' => 21]);

    expect(app(Policy::class)->ruleStatus(1))->toBe(SettingStatus::Approved);
});

it('works out each rule status from its fields', function () {
    $policy = app(Policy::class);

    expect($policy->ruleStatus(1))->toBe(SettingStatus::NeedsClientApproval)
        ->and($policy->ruleStatus(4))->toBe(SettingStatus::NotConfigured)
        ->and($policy->approvedRuleCount())->toBe(0);
});

it('logs every change with the old and new value', function () {
    $manager = manager();

    app(SaveRule::class)->handle($manager, 1, ['drivers.min_age' => 25]);

    $row = Setting::firstWhere('key', 'drivers.min_age');
    $entry = Activity::where('subject_type', $row->getMorphClass())->where('subject_id', $row->id)->where('event', 'updated')->latest('id')->first();

    expect($entry->causer_id)->toBe($manager->id)
        ->and($entry->attribute_changes['old']['value'])->toBe(21)
        ->and($entry->attribute_changes['attributes']['value'])->toBe(25);
});

it('validates values by type', function (string $key, mixed $bad) {
    $rule = PolicyCatalog::ruleForKey($key);

    app(SaveRule::class)->handle(owner(), $rule->number, [$key => $bad]);
})->with([
    'age is a whole number' => ['drivers.min_age', 'twenty'],
    'age has a floor' => ['drivers.min_age', 10],
    'money is never negative' => ['money.deposit_default_cents', -100],
    'choice must be offered' => ['money.deposit_timing', 'whenever'],
    'multichoice must be offered' => ['trip.prohibited_uses', ['smoking', 'skydiving']],
    'boolean is boolean' => ['messages.sms_enabled', 'maybe'],
])->throws(ValidationException::class);

it('only lets the owner switch cash payments on', function () {
    app(SaveRule::class)->handle(manager(), 19, ['money.cash_enabled' => true]);
})->throws(AuthorizationException::class);

it('lets the owner switch cash payments on', function () {
    app(SaveRule::class)->handle(owner(), 19, ['money.cash_enabled' => true]);

    expect(app(Policy::class)->get('money.cash_enabled'))->toBeTrue();
});

it('ignores keys that do not belong to the rule', function () {
    app(SaveRule::class)->handle(owner(), 1, ['money.cash_enabled' => true]);
})->throws(ValidationException::class);

it('serves fresh values after a save (cache is cleared)', function () {
    $policy = app(Policy::class);
    expect($policy->get('drivers.min_age'))->toBe(21);

    app(SaveRule::class)->handle(owner(), 1, ['drivers.min_age' => 25]);

    expect(app(Policy::class)->get('drivers.min_age'))->toBe(25);
});
