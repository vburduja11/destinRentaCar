<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\DriverApproval;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\LicenseImage;
use App\Models\LicenseImageView;
use App\Models\Reservation;
use App\Models\User;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/* Figma A10 "Driver approval — one at a time" (395:3759). Staff check every license by hand (rule 22). */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    Storage::fake('licenses');
    $this->travelTo('2027-06-10 14:00');
});

function waitingDriver(string $name, string $pickup, string $number): Driver
{
    $customer = Customer::create(['name' => $name, 'email' => str($name)->slug().'@example.com', 'phone' => '(555) 010-0100']);
    $reservation = Reservation::create([
        'number' => $number, 'status' => ReservationStatus::Confirmed, 'source' => 'web', 'customer_id' => $customer->id,
        'vehicle_class_id' => VehicleClass::first()->id, 'pickup_at' => $pickup, 'return_at' => now()->parse($pickup)->addDays(3),
        'days' => 3, 'subtotal_cents' => 30000, 'tax_cents' => 2250, 'total_cents' => 32250, 'quote' => [],
    ]);
    $driver = Driver::create([
        'customer_id' => $customer->id, 'name' => $name, 'email' => $customer->email, 'dob' => '1992-05-01',
        'address' => '200 Sample Ave, Tampa, FL', 'license_number' => 'S000-000-00-0000', 'license_state' => 'Florida, USA',
        'license_issued' => '2022-03-02', 'license_expires' => '2030-03-02', 'insurer' => 'Example Mutual', 'policy_number' => 'EM-0000', 'insurance_expires' => '2030-03-02',
        'status' => DriverStatus::Pending, 'submitted_at' => now()->subHour(),
    ]);
    $reservation->drivers()->attach($driver, ['role' => 'main']);
    app(LicenseImageStore::class)->store($driver, 'license', UploadedFile::fake()->image('l.jpg', 600, 400));
    app(LicenseImageStore::class)->store($driver, 'insurance', UploadedFile::fake()->image('i.jpg', 600, 400));

    return $driver;
}

it('shows the driver with the soonest pickup first, one at a time', function () {
    waitingDriver('Morgan Patel', '2027-06-14 10:00', 'DRC-10462');
    $first = waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    $this->actingAs(manager());

    $this->get(DriverApproval::getUrl())->assertOk()
        ->assertSee('Driver approval')->assertSee('1 of 2 waiting')->assertSee('How IDs are checked: by our staff, by hand')
        ->assertSee('Riley J. Brooks')->assertDontSee('Morgan Patel')
        ->assertSee('#DRC-10461')->assertSee('•••• 0000 · Florida, USA')->assertSee('Photo is clear and readable')
        ->assertSee('Photos are shown only here through a private link. Every view is logged.')
        ->assertDontSee('S000-000-00-0000');

    expect($first->id)->toBe(Driver::where('name', 'Riley J. Brooks')->value('id'));
});

it('approves a driver only once every check on the list is ticked', function () {
    $driver = waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    $staff = manager();
    $this->actingAs($staff);

    Livewire::test(DriverApproval::class)
        ->set('checks', ['photo_clear' => true, 'name_matches' => true])
        ->call('approve')
        ->assertHasErrors('checks');
    expect($driver->fresh()->status)->toBe(DriverStatus::Pending);

    Livewire::test(DriverApproval::class)
        ->set('checks', ['photo_clear' => true, 'name_matches' => true, 'not_expired' => true, 'age_ok' => true])
        ->call('approve')
        ->assertHasNoErrors()
        ->assertSee('No licenses waiting');

    $driver->refresh();
    expect($driver->status)->toBe(DriverStatus::Approved)
        ->and($driver->reviewed_by)->toBe($staff->id)
        ->and($driver->reviewed_at)->not->toBeNull()
        ->and($driver->checklist)->toBe(['photo_clear', 'name_matches', 'not_expired', 'age_ok'])
        ->and(Activity::where('description', 'Driver approved')->where('subject_id', $driver->id)->exists())->toBeTrue();
});

it('asks for a new photo or rejects only with a reason', function () {
    $a = waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    $b = waitingDriver('Morgan Patel', '2027-06-12 09:00', 'DRC-10462');
    $this->actingAs(manager());

    Livewire::test(DriverApproval::class)->call('askForNewPhoto')->assertHasErrors('reason');
    Livewire::test(DriverApproval::class)->set('reason', 'The photo is blurry.')->call('askForNewPhoto')->assertHasNoErrors();
    expect($a->fresh()->status)->toBe(DriverStatus::NeedsPhoto)->and($a->fresh()->review_reason)->toBe('The photo is blurry.');

    Livewire::test(DriverApproval::class)->set('reason', 'License is not valid in Florida.')->call('reject')->assertHasNoErrors();
    expect($b->fresh()->status)->toBe(DriverStatus::Rejected);
});

it('skips to the next driver without changing anything', function () {
    waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    waitingDriver('Morgan Patel', '2027-06-12 09:00', 'DRC-10462');
    $this->actingAs(manager());

    Livewire::test(DriverApproval::class)->assertSee('Riley J. Brooks')->call('skip')->assertSee('Morgan Patel')->assertSee('2 of 2 waiting');
    expect(Driver::where('status', DriverStatus::Pending)->count())->toBe(2);
});

it('lets only the roles the owner chose approve drivers', function () {
    waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    setPolicy('drivers.license_approver_roles', ['Owner', 'Manager']);
    $this->actingAs(counterStaff());

    Livewire::test(DriverApproval::class)
        ->assertSee('Only Owner and Manager can approve drivers')
        ->set('checks', ['photo_clear' => true, 'name_matches' => true, 'not_expired' => true, 'age_ok' => true])
        ->call('approve')->assertForbidden();
});

it('shows license photos only through a short-lived signed link, logs every view, and never caches them', function () {
    $driver = waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    $image = $driver->images()->where('kind', 'license')->sole();
    $url = URL::temporarySignedRoute('admin.license-image', now()->addMinutes(5), ['image' => $image->public_id]);
    $staff = counterStaff();

    $this->get($url)->assertRedirect();                                         // not signed in
    $this->actingAs($staff)->get(route('admin.license-image', ['image' => $image->public_id]))->assertForbidden();   // unsigned

    $response = $this->actingAs($staff)->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $view = LicenseImageView::sole();
    expect($view->user_id)->toBe($staff->id)->and($view->license_image_id)->toBe($image->id);

    $this->travel(6)->minutes();
    $this->actingAs($staff)->get($url)->assertForbidden();                      // expired
});

it('refuses license photos to signed-in users who are not staff', function () {
    $driver = waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    $image = $driver->images()->first();
    $url = URL::temporarySignedRoute('admin.license-image', now()->addMinutes(5), ['image' => $image->public_id]);

    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    expect(LicenseImageView::count())->toBe(0);
});

it('shows the waiting count on the sidebar badge', function () {
    waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    waitingDriver('Morgan Patel', '2027-06-12 09:00', 'DRC-10462');

    expect(DriverApproval::getNavigationBadge())->toBe('2');
});

it('deletes license photos after the retention period and abandoned drafts after 7 days', function () {
    setPolicy('drivers.license_retention_days', 30);
    $kept = waitingDriver('Riley J. Brooks', '2027-06-11 09:00', 'DRC-10461');
    $old = waitingDriver('Morgan Patel', '2027-04-01 09:00', 'DRC-10400');
    $old->reservations()->first()->update(['status' => ReservationStatus::Closed, 'return_at' => '2027-04-04 09:00']);
    $draft = Driver::create(['name' => 'Abandoned', 'dob' => '1990-01-01', 'license_number' => 'X1', 'license_state' => 'Florida, USA', 'license_expires' => '2030-01-01', 'status' => DriverStatus::Draft]);
    app(LicenseImageStore::class)->store($draft, 'license', UploadedFile::fake()->image('d.jpg', 300, 200));
    $draft->forceFill(['created_at' => now()->subDays(8)])->save();

    $this->artisan('licenses:purge')->assertSuccessful();

    expect($kept->images()->count())->toBe(2)
        ->and($old->images()->count())->toBe(0)
        ->and(Driver::find($draft->id))->toBeNull()
        ->and(Storage::disk('licenses')->allFiles())->toHaveCount(2)
        ->and(LicenseImage::count())->toBe(2);
});
