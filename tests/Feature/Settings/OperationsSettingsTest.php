<?php

use App\Domain\Delivery\Place;
use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Manage\PayLinks;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\TripRequest;
use App\Domain\Settings\SettingStatus;
use App\Filament\Clusters\Settings\Pages\Operations;
use App\Filament\Pages\InspectionWizard;
use App\Mail\BookingEmail;
use App\Mail\SmtpTest;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\BusinessSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\Exception\TransportException;

/*
| QA item 14 (owner, Dec 10): the missing settings: inspection checklist items, an SMTP test send and the
| pay link timing, plus sample business values that stay "Needs client approval".
*/

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    Mail::fake();
});

it('keeps the pay link timing as a setting: 72 hours, needing the client\'s approval', function () {
    $s = Setting::firstWhere('key', 'booking.pay_link_hours');
    expect($s->value)->toBe(72)->and($s->status)->toBe(SettingStatus::NeedsClientApproval);

    paymentsWorld($this);
    setPolicy('booking.pay_link_hours', 48);
    $phone = app(PhoneBookings::class)->book(
        TripRequest::fromLocal($this->mustang, '2027-06-11 10:00', '2027-06-14 10:00',
            Place::location(Location::firstWhere('code', 'office')), Place::location(Location::firstWhere('code', 'office'))),
        new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', '(555) 555-0188'), manager());

    $url = app(PayLinks::class)->send($phone);

    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect((int) $q['expires'])->toBe(now()->addHours(48)->getTimestamp());
    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => str_contains((string) $m->message->note, 'Link expires in 48 hours.'));
});

it('lets the Owner choose the inspection checks and condition areas the iPad shows', function () {
    expect(InspectionChecklist::checks())->toBe(InspectionChecklist::CHECKS)
        ->and(InspectionChecklist::areas())->toBe(InspectionChecklist::AREAS);

    $this->actingAs(owner());
    Livewire::test(Operations::class)
        ->set('data.inspections__checks', ['engine_oil', 'tires', 'headlights'])
        ->set('data.inspections__areas', ['paint', 'windshield'])
        ->call('save')->assertHasNoErrors()->assertNotified('Operations settings saved');

    expect(array_keys(InspectionChecklist::checks()))->toBe(['engine_oil', 'tires', 'headlights'])
        ->and(array_keys(InspectionChecklist::areas()))->toBe(['paint', 'windshield']);

    Storage::fake('inspections');
    $this->travelTo('2027-06-11 14:30');
    $car = Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create(['odometer' => 100]);
    $r = readyForPickup(reservationWithAgreement('DRC-10480', 'Jordan A. Reyes', '2027-06-11 15:00')->reservation);
    $r->update(['vehicle_id' => $car->id]);
    $inspection = app(Inspections::class)->start($r, InspectionKind::Pickup, counterStaff());

    Livewire::test(InspectionWizard::class, ['inspection' => $inspection->id])
        ->set('step', 2)->assertSee('Engine oil')->assertSee('Headlights, high and low')->assertDontSee('Rear axle fluid')
        ->set('step', 4)->assertSee('Windshield')->assertDontSee('Upholstery and headliner');
});

it('refuses an empty checklist', function () {
    $this->actingAs(owner());

    Livewire::test(Operations::class)->set('data.inspections__checks', [])->call('save')->assertHasErrors('data.inspections__checks');
});

it('keeps a Manager\'s pay link timing waiting for the Owner\'s approval', function () {
    $this->actingAs(manager());
    Livewire::test(Operations::class)->set('data.booking__pay_link_hours', 24)->call('save')->assertHasNoErrors();

    $s = Setting::firstWhere('key', 'booking.pay_link_hours');
    expect($s->value)->toBe(24)->and($s->status)->toBe(SettingStatus::NeedsClientApproval);

    $this->actingAs(owner());
    Livewire::test(Operations::class)->set('data.booking__pay_link_hours', 24)->call('save');
    expect(Setting::firstWhere('key', 'booking.pay_link_hours')->status)->toBe(SettingStatus::Approved);
});

it('sends an SMTP test email to the signed-in staff member and logs it', function () {
    $this->actingAs($owner = owner(['email' => 'owner@example.com']));

    Livewire::test(Operations::class)->call('sendTestEmail')->assertNotified('Test email sent to owner@example.com');

    Mail::assertSent(SmtpTest::class, fn (SmtpTest $m) => $m->hasTo('owner@example.com'));
    expect(Activity::query()->where('causer_id', $owner->id)->where('description', 'SMTP test email sent')->exists())->toBeTrue();
});

it('shows the mail server\'s own error when the test email fails', function () {
    $this->actingAs(owner(['email' => 'owner@example.com']));
    Mail::shouldReceive('to')->andThrow(new TransportException('Connection could not be established with host "smtp.example.com:587"'));

    Livewire::test(Operations::class)->call('sendTestEmail')
        ->assertNotified('The test email was not sent');
});

it('is for owners and managers only', function () {
    $this->actingAs(counterStaff());

    $this->get(Operations::getUrl())->assertForbidden();
});

it('fills sample business values outside production, marked Needs client approval, never over real ones', function () {
    Setting::firstWhere('key', 'business.whatsapp')->update(['value' => '(555) 555-0100', 'status' => SettingStatus::Approved]);

    (new BusinessSampleSeeder)->run();

    foreach (['business.legal_name', 'business.facebook_url', 'business.instagram_url'] as $key) {
        $s = Setting::firstWhere('key', $key);
        expect($s->value)->not->toBeNull()->and($s->status)->toBe(SettingStatus::NeedsClientApproval);
    }
    $whatsapp = Setting::firstWhere('key', 'business.whatsapp');
    expect($whatsapp->value)->toBe('(555) 555-0100')->and($whatsapp->status)->toBe(SettingStatus::Approved)
        ->and(Setting::firstWhere('key', 'business.facebook_url')->value)->toStartWith('https://www.example.com/');
});
