<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Privacy\CustomerPrivacy;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\CustomerProfile;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\LicenseImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/* Notion I8: an Owner-only customer data request: export a copy, or anonymise while keeping the financial records. */

beforeEach(function () {
    paymentsWorld($this);
    Storage::fake('licenses');
    Storage::fake('documents');
    $this->r = managedBooking($this, name: 'Jordan A. Reyes');
    $this->customer = $this->r->customer;
    $this->driver = Driver::create(['customer_id' => $this->customer->id, 'name' => 'Jordan A. Reyes', 'email' => 'jordan.a.reyes@example.com', 'dob' => '1990-01-01',
        'license_number' => 'R000-000-00-123-4', 'license_state' => 'Illinois, USA', 'license_expires' => '2030-01-01', 'policy_number' => 'POL-555-9876', 'status' => DriverStatus::Approved]);
    $this->r->drivers()->attach($this->driver, ['role' => 'main']);
    Storage::disk('licenses')->put('x/abc.webp', 'encrypted-bytes');
    LicenseImage::create(['driver_id' => $this->driver->id, 'kind' => 'license', 'path' => 'x/abc.webp', 'size' => 15, 'width' => 10, 'height' => 10]);
});

it('exports what we hold about a customer, masked to the last 4', function () {
    $data = app(CustomerPrivacy::class)->export($this->customer, owner());

    expect($data['customer']['email'])->toBe('jordan.a.reyes@example.com')
        ->and($data['bookings'][0]['number'])->toBe($this->r->number)
        ->and($data['drivers'][0]['license_number'])->toBe('•••• 1234')
        ->and(json_encode($data))->not->toContain('R000-000-00-123-4')->not->toContain('1990-01-01');
});

it('refuses to anonymise while a booking is still active', function () {
    expect(fn () => app(CustomerPrivacy::class)->anonymise($this->customer, owner()))->toThrow(ValidationException::class);
});

it('anonymises a customer but keeps bookings and payments', function () {
    $this->r->update(['status' => ReservationStatus::Closed]);
    $paid = $this->r->payments()->sum('amount_cents');

    app(CustomerPrivacy::class)->anonymise($this->customer->fresh(), owner());

    $c = $this->customer->fresh();
    $d = $this->driver->fresh();
    expect($c->name)->toBe('Anonymised customer')->and($c->email)->toEndWith('@anonymised.invalid')->and($c->phone)->toBeNull()->and($c->stripe_customer_id)->toBeNull()
        ->and($d->name)->toBe('Anonymised driver')->and($d->email)->toBeNull()->and($d->license_number)->not->toContain('123')->and($d->policy_number)->toBeNull()
        ->and(LicenseImage::count())->toBe(0)->and(Storage::disk('licenses')->exists('x/abc.webp'))->toBeFalse()
        ->and($this->r->fresh()->payments()->sum('amount_cents'))->toBe($paid)
        ->and(EmailLog::where('reservation_id', $this->r->id)->where('html', 'like', '%Jordan%')->exists())->toBeFalse();
});

it('lets only the owner use the privacy actions', function () {
    $this->actingAs(manager());
    $this->get(route('admin.customers.export', $this->customer))->assertForbidden();

    $this->actingAs(owner());
    $this->get(route('admin.customers.export', $this->customer))->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename=customer-'.$this->customer->id.'.json');
});

it('shows the privacy actions on the customer profile to the owner only', function () {
    $url = CustomerProfile::getUrl(['customer' => $this->customer->id]);
    $this->actingAs(manager())->get($url)->assertOk()->assertDontSee('Anonymise');
    $this->actingAs(owner())->get($url)->assertOk()->assertSee('Export data')->assertSee('Anonymise');
});
