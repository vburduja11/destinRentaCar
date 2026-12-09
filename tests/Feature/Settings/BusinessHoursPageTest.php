<?php

use App\Filament\Clusters\Settings\Pages\BusinessHours;
use App\Models\BusinessHour;
use App\Models\Closure;
use Livewire\Livewire;

/* Office hours and closures (spec tables business_hours, closures; rule 16 points here). */

beforeEach(fn () => seedSettings());

it('starts with no hours set, which means open any time', function () {
    $this->actingAs(manager())->get('/admin/settings/business-hours')->assertOk()
        ->assertSee('Business hours')
        ->assertSee('No hours set: customers can pick any time.');
});

it('saves weekly hours and closures in Central Time', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessHours::class)
        ->fillForm([
            'days' => collect(range(0, 6))->map(fn ($d) => ['weekday' => $d, 'is_closed' => $d === 0, 'opens_at' => '08:00', 'closes_at' => '18:00'])->all(),
            'closures' => [['date' => '2027-07-04', 'reason' => 'Independence Day']],
        ])
        ->call('save')->assertHasNoFormErrors();

    expect(BusinessHour::count())->toBe(7)
        ->and(BusinessHour::firstWhere('weekday', 0)->is_closed)->toBeTrue()
        ->and(BusinessHour::firstWhere('weekday', 1)->opens_at)->toBe('08:00')
        ->and(Closure::firstWhere('date', '2027-07-04')->reason)->toBe('Independence Day');
});

it('refuses a day that closes before it opens', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessHours::class)
        ->fillForm(['days' => [['weekday' => 1, 'is_closed' => false, 'opens_at' => '18:00', 'closes_at' => '08:00']]])
        ->call('save')->assertHasFormErrors(['days.0.closes_at']);
});

it('keeps counter staff out, like the rest of Settings', function () {
    $this->actingAs(counterStaff())->get('/admin/settings/business-hours')->assertForbidden();
});
