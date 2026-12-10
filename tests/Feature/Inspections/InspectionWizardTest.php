<?php

use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\InspectionWizard;
use App\Models\Inspection;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/* Figma A07 "iPad · Inspection" (388:2714): 5 steps, one job per screen, saved after each step, resumable (spec §Admin 7). */

beforeEach(function () {
    Storage::fake('inspections');
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo('2027-06-11 14:30');
    $this->clerk = counterStaff();
    $this->actingAs($this->clerk);
    $this->car = Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')
        ->create(['unit_number' => 'Unit 12', 'odometer' => 12480, 'body_type' => 'coupe']);
    $this->reservation = readyForPickup(reservationWithAgreement('DRC-10458', 'Jordan A. Reyes', '2027-06-11 15:00')->reservation);
});

function wizard(Inspection $inspection): Testable
{
    return Livewire::test(InspectionWizard::class, ['inspection' => $inspection->id]);
}

function pickupThroughSign(object $test): Inspection
{
    $inspection = app(Inspections::class)->start($test->reservation, InspectionKind::Pickup, $test->clerk);
    wizard($inspection)->set('vehicleId', $test->car->id)->set('odometer', '12480')->set('fuel', 'F')
        ->photo('dashboardPhoto', 'dash.jpg')->call('saveCarAndMiles')
        ->call('allGood')
        ->set('damageSide', 'left')->set('damageX', 80)->set('damageY', 55)->set('damageKind', 'scratch')->set('damagePart', 'Left rear bumper')
        ->call('addDamage')->call('saveDamage')
        ->call('saveCondition')
        ->set('signature', [[[10, 40], [30, 10], [50, 60], [70, 15], [90, 50]]])->call('finish');

    return $inspection->fresh();
}

it('records fuel only as E, 1/4, 1/2, 3/4 or F', function () {
    expect(array_map(fn (Fuel $f) => $f->label(), Fuel::cases()))->toBe(['E', '1/4', '1/2', '3/4', 'F'])
        ->and(Fuel::Full->quartersAbove(Fuel::Half))->toBe(2);
});

it('lists the 15 safety checks and 14 condition areas of the paper form', function () {
    expect(InspectionChecklist::CHECKS)->toHaveCount(15)->and(InspectionChecklist::AREAS)->toHaveCount(14);
});

it('starts a pickup inspection once and resumes it afterwards', function () {
    $first = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);
    $again = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);

    expect($again->id)->toBe($first->id)->and($first->status)->toBe(InspectionStatus::InProgress)->and($first->step)->toBe(1);
});

it('saves step 1: the car, the miles, the fuel and a dashboard photo kept as WebP', function () {
    $inspection = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);

    wizard($inspection)->call('saveCarAndMiles')->assertHasErrors(['vehicleId', 'odometer', 'fuel', 'dashboardPhoto']);

    wizard($inspection)->set('vehicleId', $this->car->id)->set('odometer', '12,480')->set('fuel', '3/4')
        ->photo('dashboardPhoto', 'dash.jpg')->call('saveCarAndMiles')->assertHasNoErrors()->assertSet('step', 2);

    $inspection->refresh();
    expect($inspection->vehicle_id)->toBe($this->car->id)->and($inspection->odometer)->toBe(12480)
        ->and($inspection->fuel)->toBe(Fuel::ThreeQuarter)->and($inspection->step)->toBe(2)
        ->and($this->reservation->fresh()->vehicle_id)->toBe($this->car->id);
    $photo = $inspection->photos()->sole();
    expect($photo->kind)->toBe('dashboard')->and($photo->path)->toEndWith('.webp');
    Storage::disk('inspections')->assertExists($photo->path);
});

it('marks all 15 checks OK with "Yes, all good", or only the ones picked as wrong', function () {
    $inspection = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);
    $inspection->update(['step' => 2]);

    wizard($inspection)->call('allGood')->assertSet('step', 3);
    expect(collect($inspection->fresh()->checks)->unique()->values()->all())->toBe(['ok']);

    wizard($inspection)->call('goTo', 2)->set('checks.front_brakes', 'issue')->set('checkNote', 'Squeaks when stopping')->call('saveQuickCheck')->assertSet('step', 3);
    $inspection->refresh();
    expect($inspection->checks['front_brakes'])->toBe('issue')->and($inspection->checks['seatbelts'])->toBe('ok')
        ->and($inspection->check_note)->toBe('Squeaks when stopping');
});

it('marks damage on a side of the diagram, numbered, and removes it again', function () {
    $inspection = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);
    $inspection->update(['step' => 3]);

    wizard($inspection)->call('addDamage')->assertHasErrors(['damageSide', 'damageKind']);

    $c = wizard($inspection)
        ->set('damageSide', 'left')->set('damageX', 80)->set('damageY', 55)->set('damageKind', 'scratch')->set('damagePart', 'Left rear bumper')
        ->photo('damagePhoto', 'scratch.jpg')->call('addDamage')->assertHasNoErrors()
        ->set('damageSide', 'front')->set('damageX', 50)->set('damageY', 90)->set('damageKind', 'chip')->call('addDamage')
        ->assertSee('Scratch · Left rear bumper')->assertSee('Chip · Front');

    $damages = $inspection->damages()->orderBy('number')->get();
    expect($damages->pluck('number')->all())->toBe([1, 2])->and($damages[0]->photos)->toHaveCount(1);

    $c->call('removeDamage', $damages[1]->id);
    expect($inspection->damages()->count())->toBe(1);
});

it('keeps every condition area Good unless staff change it, with a cost only on Fair or Poor', function () {
    $inspection = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);
    $inspection->update(['step' => 4]);

    wizard($inspection)->set('areas.floor_mats.rating', 'fair')->set('areas.floor_mats.cost', '25.00')->set('areas.paint.cost', '99')
        ->set('cleanliness', 'fair')->call('saveCondition')->assertHasNoErrors()->assertSet('step', 5);

    $conditions = $inspection->fresh()->conditions;
    expect($conditions['paint'])->toEqual(['rating' => 'good', 'cost_cents' => null, 'note' => null])
        ->and($conditions['floor_mats']['cost_cents'])->toBe(2500)
        ->and($inspection->fresh()->cleanliness)->toBe('fair');
});

it('finishes with the renter signature: the car goes out with the miles recorded', function () {
    $inspection = pickupThroughSign($this);

    expect($inspection->status)->toBe(InspectionStatus::Completed)->and($inspection->staff_id)->toBe($this->clerk->id)
        ->and($inspection->completed_at)->not->toBeNull()
        ->and($this->reservation->fresh()->status)->toBe(ReservationStatus::CheckedOut)
        ->and($this->car->fresh()->status)->toBe(VehicleStatus::Rented);
});

it('does not finish without the renter signature', function () {
    $inspection = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);
    $inspection->update(['step' => 5]);

    wizard($inspection)->call('finish')->assertHasErrors('signature');
    expect($inspection->fresh()->status)->toBe(InspectionStatus::InProgress);
});

it('starts the return only after the pickup, carries the pickup damage over and checks the miles', function () {
    expect(fn () => app(Inspections::class)->start($this->reservation, InspectionKind::Return, $this->clerk))
        ->toThrow(ValidationException::class);

    pickupThroughSign($this);
    $return = app(Inspections::class)->start($this->reservation, InspectionKind::Return, $this->clerk);

    expect($return->vehicle_id)->toBe($this->car->id)
        ->and($return->damages()->sole()->carried_from_id)->not->toBeNull();

    wizard($return)->set('odometer', '12000')->set('fuel', '1/2')->photo('dashboardPhoto', 'dash.jpg')->call('saveCarAndMiles')
        ->assertHasErrors(['odometer' => 'At pickup the car showed 12,480 miles. Check the dashboard again.']);
});

it('finishes the return: the booking is returned and the car goes to cleaning with its new miles', function () {
    pickupThroughSign($this);
    $return = app(Inspections::class)->start($this->reservation, InspectionKind::Return, $this->clerk);

    wizard($return)->set('odometer', '12912')->set('fuel', '1/2')->photo('dashboardPhoto', 'dash.jpg')->call('saveCarAndMiles')
        ->call('allGood')->call('saveDamage')->call('saveCondition')
        ->set('signature', [[[10, 40], [30, 10], [50, 60], [70, 15], [90, 50]]])->call('finish')
        ->assertRedirectContains('/admin/inspections/'.$return->id.'/compare');

    expect($this->reservation->fresh()->status)->toBe(ReservationStatus::Returned)
        ->and($this->car->fresh()->odometer)->toBe(12912)
        ->and($this->car->fresh()->status)->toBe(VehicleStatus::Cleaning);
});

it('finishes a self-service drop-off without the renter, but never a pickup', function () {
    $pickup = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);
    $pickup->update(['step' => 5]);
    wizard($pickup)->set('renterAbsent', true)->call('finish')->assertHasErrors('signature');

    pickupThroughSign($this);
    $return = app(Inspections::class)->start($this->reservation, InspectionKind::Return, $this->clerk);
    wizard($return)->set('odometer', '12912')->set('fuel', 'F')->photo('dashboardPhoto', 'dash.jpg')->call('saveCarAndMiles')
        ->call('allGood')->call('saveDamage')->call('saveCondition')
        ->assertSee('Renter not present (self-service drop-off)')
        ->set('renterAbsent', true)->call('finish')->assertHasNoErrors();

    expect($return->fresh()->renter_absent)->toBeTrue()
        ->and($return->fresh()->renter_signature)->toBeNull()
        ->and($this->reservation->fresh()->status)->toBe(ReservationStatus::Returned);
});

/** The renter signed the rental agreement online when booking (owner, Dec 10: nobody checks the car in with them). */
function signedOnline(object $test): void
{
    $test->reservation->agreements()->first()->update([
        'signed_via' => 'online', 'renter_signature' => [[[5, 30], [25, 8], [45, 50]]], 'renter_signed_at' => '2027-06-09 18:20',
    ]);
}

function pickupToSignStep(object $test): Inspection
{
    $inspection = app(Inspections::class)->start($test->reservation, InspectionKind::Pickup, $test->clerk);
    wizard($inspection)->set('vehicleId', $test->car->id)->set('odometer', '12480')->set('fuel', 'F')
        ->photo('dashboardPhoto', 'dash.jpg')->call('saveCarAndMiles')->call('allGood')->call('saveDamage')->call('saveCondition');

    return $inspection->fresh();
}

it('signs the pickup condition report with the agreement signature when the renter signed online', function () {
    signedOnline($this);
    $inspection = pickupToSignStep($this);

    wizard($inspection)->assertSee('Signed online with the rental agreement')->call('finish')->assertHasNoErrors();

    $inspection->refresh();
    expect($inspection->status)->toBe(InspectionStatus::Completed)
        ->and($inspection->renter_signature)->toBe([[[5, 30], [25, 8], [45, 50]]])
        ->and($inspection->renter_signed_via)->toBe('agreement_online')
        ->and($this->reservation->fresh()->status)->toBe(ReservationStatus::CheckedOut);
});

it('still asks for a drawn signature when the agreement was signed at the counter', function () {
    $this->reservation->agreements()->first()->update(['signed_via' => 'counter', 'renter_signature' => [[[5, 30], [25, 8]]]]);
    $inspection = pickupToSignStep($this);

    wizard($inspection)->assertDontSee('Signed online with the rental agreement')->call('finish')->assertHasErrors('signature');
});

it('prints the online agreement signature on the condition report', function () {
    signedOnline($this);
    $inspection = pickupToSignStep($this);
    wizard($inspection)->call('finish');

    $html = app(Documents::class)->html(DocumentKind::Inspection, $this->reservation->fresh());

    expect($html)->toContain('We hereby acknowledge the vehicle condition as outlined on this form.')
        ->toContain('Signed online with the rental agreement')
        ->toContain('Authorized signature of Destin Rent A Car');
});
