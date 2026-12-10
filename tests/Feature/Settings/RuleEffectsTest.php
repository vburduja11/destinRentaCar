<?php

use App\Domain\Agreements\AgreementSigning;
use App\Domain\Drivers\DriverReview;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Inspections\PickupReadiness;
use App\Domain\Inspections\ReturnCompare;
use App\Domain\Manage\RejectedDriverRefund;
use App\Domain\Payments\CashPayments;
use App\Domain\Payments\PaymentMethods;
use App\Domain\Settings\PolicyCatalog;
use App\Mail\BookingEmail;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Spec §12: every one of the 27 rules has a test that changes the setting and checks the effect (QA BUG-11).
| Most live next to the code they drive; the table below points at them and is itself checked. Rules 11, 13,
| 19, 23, 24 and 26 are also tested here end to end.
*/

/** rule number => [test file, a setting key the file changes] */
const RULE_TESTS = [
    1 => ['tests/Feature/Drivers/MinimumAgeTest.php', 'drivers.min_age'],
    2 => ['tests/Feature/Booking/PriceQuoteTest.php', 'drivers.under_25_rule'],
    3 => ['tests/Feature/Booking/BookingFlowTest.php', 'insurance.wording'],
    4 => ['tests/Feature/Deposits/DepositsTest.php', 'money.deposit_default_cents'],
    5 => ['tests/Feature/Deposits/DepositsTest.php', 'money.deposit_timing'],
    6 => ['tests/Feature/Deposits/DepositsTest.php', 'money.long_rental_deposit'],
    7 => ['tests/Feature/Deposits/DepositsTest.php', 'money.deposit_release_hours'],
    8 => ['tests/Feature/Inspections/ReturnCompareTest.php', 'money.mileage_overage_cents'],
    9 => ['tests/Feature/Inspections/ReturnCompareTest.php', 'money.refuel_charge_cents'],
    10 => ['tests/Feature/Admin/WorkspaceEditTest.php', 'booking.no_show_refund_bps'],
    11 => ['tests/Feature/Inspections/ReturnCompareTest.php', 'money.late_return_fee_cents'],
    12 => ['tests/Feature/Inspections/ReturnCompareTest.php', 'money.cleaning_fee_cents'],
    13 => ['tests/Feature/Settings/RuleEffectsTest.php', 'trip.prohibited_uses'],
    14 => ['tests/Feature/Booking/PriceQuoteTest.php', 'booking.addon_pricing'],
    15 => ['tests/Feature/Booking/PriceQuoteTest.php', 'delivery.airport_fee_cents'],
    16 => ['tests/Feature/Booking/TripRulesTest.php', 'trip.after_hours_returns'],
    17 => ['tests/Feature/Booking/TripRulesTest.php', 'trip.min_days'],
    18 => ['tests/Feature/Booking/AvailabilityTest.php', 'trip.turnaround_minutes'],
    19 => ['tests/Feature/Settings/RuleWiringTest.php', 'money.payment_methods'],
    20 => ['tests/Feature/Booking/PriceQuoteTest.php', 'drivers.additional_driver_fee_cents'],
    21 => ['tests/Feature/Admin/DriverApprovalTest.php', 'drivers.license_retention_days'],
    22 => ['tests/Feature/Admin/DriverApprovalTest.php', 'drivers.license_approver_roles'],
    23 => ['tests/Feature/Inspections/PickupGateTest.php', 'drivers.unapproved_at_pickup'],
    24 => ['tests/Feature/Settings/RuleWiringTest.php', 'money.driver_rejected_refund'],
    25 => ['tests/Feature/Agreements/AgreementSigningTest.php', 'booking.signing'],
    26 => ['tests/Feature/Settings/RuleEffectsTest.php', 'messages.sms_enabled'],
    27 => ['tests/Feature/Booking/BookingFlowTest.php', 'money.sales_tax_bps'],
];

it('has a test for each of the 27 rules that uses the rule\'s own setting', function () {
    $rules = collect(PolicyCatalog::rules())->keyBy('number');
    expect(array_keys(RULE_TESTS))->toBe($rules->keys()->sort()->values()->all());

    foreach (RULE_TESTS as $number => [$file, $key]) {
        expect(collect($rules[$number]->fields)->pluck('key'))->toContain($key)
            ->and(base_path($file))->toBeFile()
            ->and(file_get_contents(base_path($file)))->toContain("'{$key}'");
    }
});

/* ---- the six checked here end to end ---- */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    Mail::fake();
});

it('rule 11: a return past the grace minutes adds the late fee, by the hour', function () {
    Storage::fake('inspections');
    $this->travelTo('2027-06-14 17:10');   // booked return 15:00 UTC
    $car = Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create(['odometer' => 100, 'tank_gallons' => 16]);
    $r = reservationWithAgreement('DRC-10470', 'Jordan A. Reyes')->reservation;
    $r->update(['vehicle_id' => $car->id]);
    foreach ([InspectionKind::Pickup, InspectionKind::Return] as $kind) {
        $return = Inspection::create(['reservation_id' => $r->id, 'vehicle_id' => $car->id, 'kind' => $kind, 'status' => InspectionStatus::Completed,
            'step' => 5, 'odometer' => 100, 'fuel' => Fuel::Full, 'cleanliness' => 'good', 'staff_id' => counterStaff()->id, 'completed_at' => now(), 'checks' => [], 'conditions' => []]);
    }
    $late = fn () => collect(app(ReturnCompare::class)->for($return->fresh())->charges)->keyBy('key')->get('late_return');

    setPolicy('trip.late_return_grace_minutes', 180);
    setPolicy('money.late_return_fee_cents', 1500);
    setPolicy('money.late_return_fee_per', 'hour');
    expect($late())->toBeNull();

    setPolicy('trip.late_return_grace_minutes', 30);
    expect($late()->label)->toBe('Late return · 3 hours')->and($late()->amountCents)->toBe(4500);
});

it('rule 13: the agreement lists exactly the prohibited uses that are set', function () {
    expect(AgreementSigning::termLabel('prohibited'))->toBe('Prohibited uses: smoking, pets, off-road driving, leaving Florida');

    setPolicy('trip.prohibited_uses', ['pets', 'leaving_florida']);
    expect(AgreementSigning::termLabel('prohibited'))->toBe('Prohibited uses: pets, leaving Florida');

    setPolicy('trip.prohibited_uses', []);
    expect(AgreementSigning::termLabel('prohibited'))->toBe('Prohibited uses');
});

it('rule 19: wallets follow the accepted methods and cash stays off until the Owner turns it on', function () {
    setPolicy('money.payment_methods', ['card', 'google_pay']);
    expect(app(PaymentMethods::class)->wallets())->toBe(['applePay' => 'never', 'googlePay' => 'auto'])
        ->and(app(CashPayments::class)->enabled())->toBeFalse();

    setPolicy('money.cash_enabled', true);
    expect(app(CashPayments::class)->enabled())->toBeTrue();
});

it('rule 23: the waiting message and the pickup gate follow the rule', function () {
    $this->travelTo('2027-06-11 16:00');
    $r = reservationWithAgreement('DRC-10471', 'Jordan A. Reyes')->reservation;
    $driver = Driver::create(['customer_id' => $r->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-04-18', 'license_number' => 'D000-0000-0000',
        'license_state' => 'Florida, USA', 'license_expires' => '2030-04-18', 'status' => DriverStatus::Pending, 'submitted_at' => now()]);
    $r->drivers()->attach($driver, ['role' => 'main']);

    setPolicy('drivers.approval_target_hours', 2);
    setPolicy('drivers.unapproved_at_pickup', 'block_pickup');
    expect(app(DriverReview::class)->waitingMessage())->toBe('Usually within 2 hours.')
        ->and(app(PickupReadiness::class)->missing($r))->toContain('License not approved for Jordan A. Reyes (no pickup until approved)');

    setPolicy('drivers.unapproved_at_pickup', 'check_at_counter');
    expect(app(PickupReadiness::class)->missing($r))->toContain('License not approved for Jordan A. Reyes (check it now in Driver approval)');
});

it('rule 24: a rejected driver gets the refund the rule sets', function () {
    $this->travelTo('2027-06-08 12:00');
    $r = bookingWithSavedCard($this, 'DRC-10472');
    $driver = Driver::create(['customer_id' => $r->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-04-18', 'license_number' => 'D000-0000-0000',
        'license_state' => 'Florida, USA', 'license_expires' => '2030-04-18', 'status' => DriverStatus::Rejected]);
    $r->drivers()->attach($driver, ['role' => 'main']);
    $refunds = app(RejectedDriverRefund::class);

    expect($refunds->quote($r)->refundCents)->toBe(32250);   // sample default: full
    setPolicy('money.driver_rejected_refund', 'none');
    expect(app(RejectedDriverRefund::class)->quote($r)->refundCents)->toBe(0);
    setPolicy('money.driver_rejected_refund', null);
    expect(fn () => app(RejectedDriverRefund::class)->quote($r))->toThrow(ValidationException::class, 'rule 24');
});

it('rule 26: no text message is ever sent; email is the only channel, SMS on or off', function () {
    Notification::fake();
    paymentsWorld($this);

    foreach ([false, true] as $sms) {
        setPolicy('messages.sms_enabled', $sms);
        $sms ? managedBooking($this, '2027-06-20 10:00', '2027-06-23 10:00', name: 'Sam R. Ortiz') : managedBooking($this);
    }

    Notification::assertNothingSent();
    Mail::assertSent(BookingEmail::class);
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
    expect(array_keys($composer['require']))->not->toContain('laravel/vonage-notification-channel')->not->toContain('twilio/sdk');
});
