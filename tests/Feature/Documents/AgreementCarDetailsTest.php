<?php

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Inspections\InspectionStatus;
use App\Models\Document;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Storage;

/*
| The agreement is signed online before a car is given, so its first PDF can't name one. When the pickup
| inspection finishes, a new version names the actual car (plate, color, year/make/model, VIN). Figma 418:890.
*/

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    Storage::fake('documents');
    $this->travelTo('2027-06-11 14:30');
    $this->agreement = reservationWithAgreement('DRC-10482', 'Jordan A. Reyes');
    $this->agreement->update(['status' => AgreementStatus::Signed, 'signed_at' => now()]);
    $this->r = $this->agreement->reservation;
    $this->car = Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')
        ->create(['plate' => 'SAMPLE3', 'plate_state' => 'FL', 'color' => 'Race red', 'year' => 2026, 'make' => 'Ford', 'model' => 'Mustang', 'vin' => 'SAMPLE0000000003X']);
});

function agreementText($r, $agreement): string
{
    return trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', app(Documents::class)->html(DocumentKind::Agreement, $r, $agreement)))));
}

it('prints the car once per field, as in Figma: vehicle, color, year/make/model, plate, VIN', function () {
    $this->r->update(['vehicle_id' => $this->car->id]);
    $text = agreementText($this->r->fresh(), $this->agreement);

    expect($text)->toContain('Color Race red')->toContain('Year / make / model 2026 Ford Mustang')->toContain('Plate FL SAMPLE3')->toContain('VIN SAMPLE0000000003X')
        ->and(substr_count($text, 'Plate FL SAMPLE3'))->toBe(1);
});

it('fills year/make/model from the vehicle model when the car record has none', function () {
    $this->car->update(['year' => null, 'make' => null, 'model' => null]);
    $this->r->update(['vehicle_id' => $this->car->id]);
    $text = agreementText($this->r->fresh(), $this->agreement);

    expect($text)->toContain('Year / make / model Ford Mustang');
});

it('issues a new agreement PDF naming the car when the pickup inspection finishes', function () {
    $first = app(Documents::class)->issue(DocumentKind::Agreement, $this->r, $this->agreement);   // signed online, no car yet
    $inspection = Inspection::create(['reservation_id' => $this->r->id, 'vehicle_id' => $this->car->id, 'kind' => InspectionKind::Pickup, 'status' => InspectionStatus::InProgress,
        'step' => 5, 'odometer' => 12480, 'fuel' => Fuel::Full, 'cleanliness' => 'good', 'checks' => [], 'conditions' => []]);

    app(Inspections::class)->finish($inspection, ['strokes' => [[[1, 1], [2, 2]]]], counterStaff());

    $latest = app(Documents::class)->latest($this->r->fresh(), DocumentKind::Agreement, $this->agreement);
    expect($latest->version)->toBe($first->version + 1)
        ->and(Document::query()->where('kind', DocumentKind::Agreement)->count())->toBe(2)
        ->and(app(Documents::class)->contents($latest))->toStartWith('%PDF');
    expect(agreementText($this->r->fresh(), $this->agreement))->toContain('Plate FL SAMPLE3');
});

it('fits the terms on one page in two columns: the agreement is 3 pages, signatures on page 3', function () {
    $pdf = app(Documents::class)->pdf(DocumentKind::Agreement, $this->r, $this->agreement);

    expect(preg_match_all('#/Type\s*/Page[^s]#', $pdf))->toBe(3)
        ->and(agreementText($this->r, $this->agreement))->toContain('Terms on page 2. Signatures on page 3.');
});

// Owner, Dec 10: the agreement PDF shows the full date of birth, license and policy numbers, and the city.
it('prints the renter\'s full DOB, license and policy numbers and the home city, readable', function () {
    $driver = Driver::create([
        'customer_id' => $this->r->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-04-02',
        'address' => '100 Example St', 'address_city' => 'Springfield', 'address_state' => 'Illinois, USA', 'address_zip' => '62701',
        'license_number' => 'R123-4567-8901', 'license_state' => 'Illinois, USA', 'license_expires' => '2030-01-01',
        'insurer' => 'Example Mutual', 'policy_number' => 'EM-9988-7766', 'status' => DriverStatus::Approved,
    ]);
    $this->r->drivers()->attach($driver, ['role' => 'main']);

    $text = agreementText($this->r->fresh(), $this->agreement);

    expect($text)->toContain('Date of birth Apr 2, 1990')->toContain("Driver's license no. R123-4567-8901")
        ->toContain('Policy no. EM-9988-7766')->toContain('100 Example St')->toContain('City Springfield')->toContain('State / ZIP IL 62701')
        ->and($driver->homeAddress())->toBe('100 Example St, Springfield, IL 62701')
        ->and(app(Documents::class)->html(DocumentKind::Agreement, $this->r->fresh(), $this->agreement))->toContain('.grid .k { font-size: 6.2pt;');
});
