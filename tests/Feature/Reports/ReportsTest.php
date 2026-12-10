<?php

use App\Domain\Payments\PaymentStatus;
use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\Reports;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\Reports as ReportsPage;
use App\Filament\Pages\VehiclePerformance;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Support\LocalTime;
use Livewire\Livewire;

/* Figma A13 (396:4852): revenue, bookings, average trip, utilisation, by month and by source; vehicle performance; CSV. Owner and Manager only. */

beforeEach(function () {
    $this->travelTo(LocalTime::toUtc('2027-06-20 12:00'));
    $this->cars = Vehicle::factory()->count(4)->create();
});

function reportBooking(array $attrs): Reservation
{
    return Reservation::factory()->create($attrs);
}

function reportPayment(Reservation $r, int $cents, string $when, string $purpose = 'booking'): Payment
{
    return Payment::create(['reservation_id' => $r->id, 'customer_id' => $r->customer_id, 'purpose' => $purpose, 'method' => 'card', 'status' => PaymentStatus::Succeeded,
        'amount_cents' => $cents, 'idempotency_key' => 'k-'.uniqid(), 'paid_at' => LocalTime::toUtc($when)]);
}

it('adds up revenue, bookings, average trip and bookings by source for the period', function () {
    $a = reportBooking(['source' => 'web', 'days' => 3, 'created_at' => LocalTime::toUtc('2027-06-02 10:00'), 'vehicle_id' => $this->cars[0]->id]);
    $b = reportBooking(['source' => 'phone', 'days' => 5, 'created_at' => LocalTime::toUtc('2027-06-05 10:00')]);
    reportBooking(['source' => 'walk_in', 'days' => 1, 'created_at' => LocalTime::toUtc('2027-05-30 10:00')]);   // last month
    reportBooking(['source' => 'web', 'days' => 9, 'status' => ReservationStatus::Cancelled, 'created_at' => LocalTime::toUtc('2027-06-06 10:00')]);
    reportPayment($a, 30000, '2027-06-02 10:01');
    reportPayment($b, 50000, '2027-06-05 10:01');
    reportPayment($b, 25000, '2027-06-06 10:00', 'deposit');                 // a hold is not revenue
    reportPayment($a, 2475, '2027-06-08 10:00', 'deposit_kept');             // kept from the deposit is
    $a->payments()->first()->refunds()->create(['reservation_id' => $a->id, 'amount_cents' => 1000, 'reason' => 'x', 'status' => 'succeeded', 'idempotency_key' => 'r1', 'refunded_at' => LocalTime::toUtc('2027-06-09 10:00')]);

    $s = app(Reports::class)->summary(ReportPeriod::preset('month'));

    expect($s['revenue'])->toBe(30000 + 50000 + 2475 - 1000)
        ->and($s['bookings'])->toBe(2)
        ->and($s['average_days'])->toBe(4.0)
        ->and($s['by_source'])->toBe(['web' => 1, 'phone' => 1, 'walk_in' => 0]);
});

it('works out fleet utilisation from rented car-days', function () {
    $fleet = Vehicle::query()->whereNot('status', 'retired')->count();
    reportBooking(['status' => ReservationStatus::Returned, 'vehicle_id' => $this->cars[0]->id,
        'pickup_at' => LocalTime::toUtc('2027-06-01 00:00'), 'return_at' => LocalTime::toUtc('2027-06-11 00:00')]);

    $p = ReportPeriod::custom('2027-06-01', '2027-06-10');
    expect(app(Reports::class)->summary($p)['utilisation'])->toBe((int) round(100 / $fleet));
});

it('shows revenue by month across the year with the current month last', function () {
    $r = reportBooking(['created_at' => LocalTime::toUtc('2027-03-02 10:00')]);
    reportPayment($r, 12345, '2027-03-02 10:00');

    $months = app(Reports::class)->revenueByMonth(ReportPeriod::preset('year'));
    expect(array_column($months, 'label'))->toBe(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'])
        ->and($months[2]['cents'])->toBe(12345);
});

it('ranks vehicles by net after costs', function () {
    $r = reportBooking(['vehicle_id' => $this->cars[0]->id, 'status' => ReservationStatus::Returned, 'days' => 4,
        'pickup_at' => LocalTime::toUtc('2027-06-01 10:00'), 'return_at' => LocalTime::toUtc('2027-06-05 10:00')]);
    reportPayment($r, 40000, '2027-06-01 10:00');
    VehicleCost::factory()->create(['vehicle_id' => $this->cars[0]->id, 'amount_cents' => 15000, 'incurred_on' => '2027-06-03']);

    $row = collect(app(Reports::class)->vehicles(ReportPeriod::preset('month')))->firstWhere('id', $this->cars[0]->id);
    expect($row['revenue'])->toBe(40000)->and($row['costs'])->toBe(15000)->and($row['net'])->toBe(25000)->and($row['days'])->toBe(4);
});

it('is for owners and managers only', function () {
    $this->actingAs(counterStaff());
    $this->get(ReportsPage::getUrl())->assertForbidden();
    $this->get(VehiclePerformance::getUrl())->assertForbidden();
    $this->get(route('admin.reports.csv'))->assertForbidden();

    $this->actingAs(manager());
    Livewire::test(ReportsPage::class)->assertSee('Revenue')->assertSee('Bookings by source')->set('range', 'quarter')->assertOk();
    $this->get(VehiclePerformance::getUrl())->assertOk();
});

it('exports the bookings in the period as CSV', function () {
    $r = reportBooking(['source' => 'phone', 'created_at' => LocalTime::toUtc('2027-06-02 10:00')]);
    reportPayment($r, 30000, '2027-06-02 10:01');
    $this->actingAs(owner());

    $res = $this->get(route('admin.reports.csv', ['range' => 'month']));
    $res->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = $res->streamedContent();
    expect($csv)->toStartWith("Booking,Created,Source,Status,Customer,Car,Pickup,Return,Days,Total,Paid,Refunded\n")
        ->toContain($r->number.',')->toContain(',Phone,')->toContain(',300.00,');
});
