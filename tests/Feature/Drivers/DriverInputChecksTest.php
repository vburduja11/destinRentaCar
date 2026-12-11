<?php

use App\Domain\Drivers\DriverChecks;
use App\Livewire\Booking\BookingFlow;
use App\Models\Driver;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| fix/input-validation · booking step 4: one test per rule, passing and failing. The trip is Fri Jun 11 – Mon Jun 14
| 2027 (Central Time), so with the 1-day buffer a license or policy must run until at least Tue Jun 15.
*/

beforeEach(function () {
    paymentsWorld($this);
    Storage::fake('licenses');
});

/** The drivers step with every field valid and both photos added (license and insurance card). */
function validDrivers(array $renter = [], array $license = []): Testable
{
    // Several tries in one test: let go of the car the last try held.
    ReservationHold::query()->delete();

    return Livewire::withQueryParams(['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'office', 'return_place' => 'office'])
        ->test(BookingFlow::class)
        ->call('select', 'ford-mustang')->call('next')
        ->set('renter', $renter + [
            'name' => 'Jordan A. Reyes', 'email' => 'jordan.reyes@example.com', 'phone' => '(850) 555-0142',
            'dob' => '1990-04-02', 'address' => '1 Example St', 'city' => 'Destin', 'homeState' => 'Florida, USA', 'zip' => '32541',
            'insurer' => 'Example Mutual', 'policy' => 'EM-9988-7766', 'insured' => 'Jordan A. Reyes', 'insuranceExpires' => '2027-12-31',
        ])
        ->set('license', $license + ['name' => 'Jordan A. Reyes', 'number' => 'R123-456-789', 'state' => 'Florida, USA', 'issued' => '2020-01-01', 'expires' => '2030-01-01'])
        ->set('consent', true)
        ->photo('licensePhoto', 'license.jpg')
        ->photo('insurancePhoto', 'insurance.jpg');
}

it('moves on when every field is valid', function () {
    validDrivers()->call('next')->assertHasNoErrors()->assertSet('step', 'review');
});

// ── 1. Driver's license ──────────────────────────────────────────────────────

it('blocks a license that expired today, ends mid-trip or on the return day; passes one valid past the buffer', function (string $expires, bool $ok) {
    $flow = validDrivers(license: ['expires' => $expires])->call('next');
    $ok ? $flow->assertHasNoErrors('license.expires')
        : $flow->assertHasErrors(['license.expires' => DriverChecks::LICENSE_ENDS])->assertSet('step', 'drivers');
})->with([
    'expired today' => [fn () => now('America/Chicago')->toDateString(), false],
    'ends mid-trip' => ['2027-06-12', false],
    'ends on the return day' => ['2027-06-14', false],
    'ends the day after the return' => ['2027-06-15', true],
]);

it('uses the buffer from the settings', function () {
    setPolicy('drivers.document_buffer_days', 0);
    validDrivers(license: ['expires' => '2027-06-14'])->call('next')->assertHasNoErrors('license.expires');
});

it('refuses an issue date in the future', function () {
    validDrivers(license: ['issued' => now()->addDays(3)->toDateString()])->call('next')
        ->assertHasErrors(['license.issued' => 'The issue date cannot be in the future.']);
    validDrivers(license: ['issued' => now()->subDay()->toDateString()])->call('next')->assertHasNoErrors('license.issued');
});

it('blocks drivers under the minimum age and notes the under-25 rule', function () {
    validDrivers(['dob' => '2007-06-12'])->call('next')->assertHasErrors(['renter.dob' => 'Main driver must be 21 or older']);
    validDrivers(['dob' => '2006-06-11'])->call('next')->assertHasNoErrors('renter.dob');

    validDrivers(['dob' => '2004-01-01'])->assertSee('Drivers under 25:');
    validDrivers(['dob' => '1990-01-01'])->assertDontSee('Drivers under 25:');

    setPolicy('drivers.min_age', 25);
    validDrivers(['dob' => '2004-01-01'])->call('next')->assertHasErrors(['renter.dob' => 'Main driver must be 25 or older']);
});

it('stores the license number trimmed and uppercased, and refuses odd characters or lengths', function () {
    validDrivers(license: ['number' => '  r123-456 789 '])->call('next')->assertHasNoErrors();
    expect(Driver::sole()->license_number)->toBe('R123-456789');

    validDrivers(license: ['number' => 'R1'])->call('next')->assertHasErrors(['license.number' => 'Use 4–20 letters, numbers or dashes, as on the license.']);
    validDrivers(license: ['number' => 'R123/456'])->call('next')->assertHasErrors('license.number');
    validDrivers(license: ['number' => str_repeat('A', 21)])->call('next')->assertHasErrors('license.number');
});

it('needs the issuing state or country from the list', function () {
    validDrivers(license: ['state' => ''])->call('next')->assertHasErrors(['license.state' => 'required']);
    validDrivers(license: ['state' => 'Atlantis'])->call('next')->assertHasErrors(['license.state' => 'Choose the state or country from the list.']);
});

it('warns and flags for staff when the name on the license differs, without blocking', function () {
    validDrivers(license: ['name' => 'Sam R. Ortiz'])
        ->assertSee('The name on the license does not match Jordan A. Reyes.')
        ->call('next')->assertHasNoErrors()->assertSet('step', 'review');
    expect(Driver::sole()->review_flags)->toBe(['license_name']);

    validDrivers(license: ['name' => 'JORDAN REYES'])->call('next');
    expect(Driver::query()->latest('id')->first()->review_flags)->toBeNull();
});

// ── 2. Insurance (every booking) ─────────────────────────────────────────────

it('requires the insurer, policy number, end date and the insurance card', function () {
    validDrivers(['insurer' => '', 'policy' => '', 'insuranceExpires' => ''])->set('insurancePhoto', null)->call('next')
        ->assertHasErrors(['renter.insurer' => 'required', 'renter.policy' => 'required', 'renter.insuranceExpires' => 'required', 'insurancePhoto' => 'required']);
});

it('blocks a policy that is expired or ends before the trip is over', function (string $ends, bool $ok) {
    $flow = validDrivers(['insuranceExpires' => $ends])->call('next');
    $ok ? $flow->assertHasNoErrors('renter.insuranceExpires')
        : $flow->assertHasErrors(['renter.insuranceExpires' => DriverChecks::INSURANCE_ENDS]);
})->with([
    'expired' => [fn () => now('America/Chicago')->subDay()->toDateString(), false],
    'ends mid-trip' => ['2027-06-13', false],
    'ends the day after the return' => ['2027-06-15', true],
]);

it('flags a policy in someone else\'s name for staff, without blocking', function () {
    validDrivers(['insured' => 'Sam R. Ortiz'])
        ->assertSee('The name on the policy does not match a driver on this booking.')
        ->call('next')->assertHasNoErrors();
    expect(Driver::sole()->review_flags)->toBe(['insured_name'])
        ->and(Driver::sole()->insured_name)->toBe('Sam R. Ortiz');
});

// ── 3. Uploads ───────────────────────────────────────────────────────────────

it('needs the license photo', function () {
    validDrivers()->set('licensePhoto', null)->call('next')
        ->assertHasErrors(['licensePhoto' => 'Add a photo of your driver’s license.']);
});

it('refuses photos that are too small, blank, not JPG/PNG, or the same picture as the license', function () {
    validDrivers()->photo('licensePhoto', 'small.jpg', photoBytes('small.jpg', 1000, 600))->call('next')
        ->assertHasErrors(['licensePhoto' => 'That photo is too small to read. Take it closer, at least 800 pixels on the short side.']);

    validDrivers()->photo('licensePhoto', 'blank.jpg', photoBytes('blank.jpg', blank: true))->call('next')
        ->assertHasErrors(['licensePhoto' => 'That photo looks blank. Take it again with the whole card in view.']);

    validDrivers()->photo('insurancePhoto', 'card.pdf', '%PDF-1.4 raw pdf')->call('next')
        ->assertHasErrors(['insurancePhoto' => 'Upload a JPG, PNG, HEIC or PDF file.']);

    $same = photoBytes('front.jpg');
    validDrivers()->photo('licensePhoto', 'license.jpg', $same)->photo('insurancePhoto', 'insurance.jpg', $same)->call('next')
        ->assertHasErrors(['insurancePhoto' => 'This is the same picture as the driver’s license. Please upload the insurance card.'])
        ->assertHasNoErrors('licensePhoto');
});

it('stores the license and insurance card as WebP with their upload hash', function () {
    validDrivers()->call('next');
    $images = Driver::sole()->images()->get();

    expect($images->pluck('kind')->sort()->values()->all())->toBe(['insurance', 'license'])
        ->and($images->pluck('content_hash')->filter()->unique())->toHaveCount(2);
});

// ── 4. Phone ─────────────────────────────────────────────────────────────────

it('stores the phone in E.164 and refuses numbers that cannot be real', function () {
    validDrivers(['phone' => '850.555.0142'])->call('next')->assertHasNoErrors();
    expect(Driver::sole()->phone)->toBe('+18505550142')->and(Driver::sole()->phoneDisplay())->toBe('(850) 555-0142');

    validDrivers(['phone' => '555-0142'])->call('next')->assertHasErrors(['renter.phone' => DriverChecks::PHONE_FORMAT]);
    validDrivers(['phone' => '(123) 456-7890'])->call('next')->assertHasErrors('renter.phone');

    validDrivers(['phone' => '+44 7400 123456'])->call('next')->assertHasNoErrors();
    expect(Driver::query()->latest('id')->first()->phone)->toBe('+447400123456');
});

// ── 5. Email and names ───────────────────────────────────────────────────────

it('stores the email trimmed and lowercased, and refuses a domain with no mail server', function () {
    validDrivers(['email' => '  Jordan.Reyes@Example.COM '])->call('next')->assertHasNoErrors();
    expect(Driver::sole()->email)->toBe('jordan.reyes@example.com');

    validDrivers(['email' => 'jordan@no-dns-here.invalid'])->call('next')
        ->assertHasErrors(['renter.email' => "We can't find that email domain. Check the spelling."]);
    validDrivers(['email' => 'jordan@gmail'])->call('next')->assertHasErrors('renter.email');
});

it('cleans names and refuses digits or symbols', function () {
    validDrivers(['name' => '  jordan   a. reyes ', 'insured' => 'jordan a. reyes'], ['name' => 'JORDAN A. REYES'])->call('next')->assertHasNoErrors();
    expect(Driver::sole()->name)->toBe('Jordan A. Reyes')->and(Driver::sole()->license_name)->toBe('Jordan A. Reyes');

    validDrivers(['name' => 'Jordan R3yes'])->call('next')->assertHasErrors(['renter.name' => DriverChecks::NAME_FORMAT]);
});

it('keeps everything the renter typed when a check fails', function () {
    validDrivers(['phone' => 'nope'], ['number' => 'R1'])->call('next')
        ->assertSet('renter.name', 'Jordan A. Reyes')->assertSet('license.number', 'R1')->assertSet('renter.phone', 'nope')
        ->assertDispatched('drc-invalid');
});

// Home address split (owner, Dec 10): street, city, state and ZIP; a US address needs a 5-digit ZIP or ZIP+4.
it('asks for the city, state and a real ZIP for a US home address, and saves them', function (array $renter, ?string $error) {
    $c = validDrivers($renter)->call('next');
    $error === null ? $c->assertHasNoErrors() : $c->assertHasErrors([$error]);
})->with([
    'ZIP+4' => [['zip' => '32541-1234'], null],
    'no ZIP, Canada' => [['zip' => '', 'homeState' => 'Canada'], null],
    'no ZIP in the US' => [['zip' => ''], 'renter.zip'],
    'short ZIP' => [['zip' => '3254'], 'renter.zip'],
    'no city' => [['city' => ''], 'renter.city'],
    'digits in city' => [['city' => 'Destin 9'], 'renter.city'],
    'state not on the list' => [['homeState' => 'Atlantis'], 'renter.homeState'],
]);

it('stores the split home address and shows it as one line', function () {
    validDrivers(['address' => '1 Example St', 'city' => 'destin', 'zip' => '32541'])->call('next')->assertHasNoErrors();

    expect(Driver::sole()->homeAddress())->toBe('1 Example St, destin, FL 32541');
});
