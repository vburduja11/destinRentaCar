<?php

use App\Domain\Drivers\DriverStatus;
use App\Filament\Pages\DriverApproval;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Driver;
use App\Models\LicenseImage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/* When something happens (accident, ticket, damage claim), staff can open the full license and insurance details from the booking. Every look is logged. */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    Storage::fake('licenses');
    $this->r = managedBooking($this, name: 'Jordan A. Reyes');
    $this->driver = Driver::create(['customer_id' => $this->r->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'address' => '12 Sample St, Springfield, IL',
        'license_number' => 'R000-000-00-123-4', 'license_state' => 'Illinois, USA', 'license_issued' => '2022-01-01', 'license_expires' => '2030-01-01',
        'insurer' => 'Sample Mutual', 'policy_number' => 'POL-555-9876', 'status' => DriverStatus::Pending, 'submitted_at' => now()]);
    $this->r->drivers()->attach($this->driver, ['role' => 'main']);
});

it('records when the insurance card expires during approval and flags it if it ends before the return', function () {
    $this->actingAs(manager());
    Livewire::test(DriverApproval::class, ['driver' => $this->driver->id])
        ->set('insuranceExpires', '2027-06-12')->call('saveInsuranceExpiry')
        ->assertSee('Jun 12, 2027')->assertSee('ends before the return');

    expect($this->driver->fresh()->insurance_expires->toDateString())->toBe('2027-06-12');
});

it('keeps details masked on the booking until staff choose to show them, and logs that', function () {
    $this->actingAs(counterStaff());
    $page = Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])->set('tab', 'drivers')
        ->assertSee('Show ID details')->assertDontSee('POL-555-9876')->assertDontSee('R000-000-00-123-4');

    $page->call('showIdDetails', $this->driver->id)
        ->assertSee('R000-000-00-123-4')->assertSee('1990-01-01')->assertSee('12 Sample St')
        ->assertSee('Sample Mutual')->assertSee('POL-555-9876')->assertSee('Jan 1, 2030');

    expect(Activity::where('description', 'like', 'ID details shown on booking '.$this->r->number.'%')->count())->toBe(1);
});

it('links the photos while they are on file and says when they were deleted', function () {
    $this->actingAs(manager());
    LicenseImage::create(['driver_id' => $this->driver->id, 'kind' => 'insurance', 'path' => 'x/i.webp.enc', 'size' => 1, 'width' => 1, 'height' => 1]);

    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])->set('tab', 'drivers')->call('showIdDetails', $this->driver->id)
        ->assertSee('View insurance card photo')->assertSee('License photo deleted');
});

it('does not show ID details for a driver who is not on this booking', function () {
    $other = Driver::create(['name' => 'Sam R. Ortiz', 'dob' => '1992-02-02', 'license_number' => 'S000', 'license_state' => 'Florida, USA', 'license_expires' => '2030-02-02', 'status' => DriverStatus::Approved]);
    $this->actingAs(manager());

    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])->call('showIdDetails', $other->id)->assertNotFound();
});
