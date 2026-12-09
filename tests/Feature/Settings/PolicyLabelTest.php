<?php

use App\Domain\Settings\SettingStatus;
use Illuminate\Support\Facades\Blade;

/* The owner asked to take the approval texts off every screen (Dec 9). The statuses are still stored. */

it('shows no approval texts anywhere by default', function (string $variant) {
    expect(trim(Blade::render('<x-policy-label :variant="$v" />', ['v' => $variant])))->toBe('');
})->with(['needs_approval', 'not_configured', 'price_tbc', 'policy_pending']);

it('can bring the violet labels back with one switch', function (string $variant, string $text) {
    config(['drc.approval_labels' => true]);
    $html = Blade::render('<x-policy-label :variant="$v" />', ['v' => $variant]);

    expect($html)->toContain($text)->toContain('text-policy')->toContain('bg-policy-bg');
})->with([
    ['needs_approval', 'Needs client approval'],
    ['not_configured', 'Not configured'],
    ['price_tbc', 'Price to be confirmed'],
    ['policy_pending', 'Policy pending'],
]);

it('maps a setting status to a label when switched on, and shows nothing once approved', function () {
    config(['drc.approval_labels' => true]);

    expect(Blade::render('<x-policy-label :status="$s" />', ['s' => SettingStatus::NotConfigured]))->toContain('Not configured');
    expect(trim(Blade::render('<x-policy-label :status="$s" />', ['s' => SettingStatus::Approved])))->toBe('');
});
