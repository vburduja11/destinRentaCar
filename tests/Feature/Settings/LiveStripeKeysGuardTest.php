<?php

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\SaveRule;
use App\Domain\Settings\Actions\SetLiveKeysOverride;
use App\Domain\Settings\LiveStripeKeysGuard;
use App\Domain\Settings\PolicyCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => seedSettings());

it('always allows test keys', function () {
    expect(app(LiveStripeKeysGuard::class)->allows('sk_test_123'))->toBeTrue();
    expect(app(LiveStripeKeysGuard::class)->allows(''))->toBeTrue();
});

it('refuses live keys while any rule needs approval', function () {
    expect(app(LiveStripeKeysGuard::class)->allows('sk_live_123'))->toBeFalse();
    expect(app(LiveStripeKeysGuard::class)->allows('rk_live_123'))->toBeFalse();
});

it('allows live keys once all 27 rules are approved', function () {
    $owner = owner();
    foreach (PolicyCatalog::rules() as $rule) {
        $values = [];
        foreach ($rule->fields as $field) {
            $values[$field->key] = sampleValueFor($field);
        }
        app(SaveRule::class)->handle($owner, $rule->number, $values);
        app(ApproveRule::class)->handle($owner, $rule->number);
    }

    expect(app(LiveStripeKeysGuard::class)->allows('sk_live_123'))->toBeTrue();
});

it('lets the owner override, and only the owner', function () {
    app(SetLiveKeysOverride::class)->handle(owner(), true, 'Launch day, attorney sign-off pending on rule 3');

    expect(app(LiveStripeKeysGuard::class)->allows('sk_live_123'))->toBeTrue();
});

it('requires a reason for the override', function () {
    app(SetLiveKeysOverride::class)->handle(owner(), true, '');
})->throws(ValidationException::class);

it('does not let a manager override', function () {
    app(SetLiveKeysOverride::class)->handle(manager(), true, 'please');
})->throws(AuthorizationException::class);
