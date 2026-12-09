<?php

/* Test helper: one customer trying to hold a car, run as its own process. Prints WON or LOST. */

use App\Domain\Delivery\Place;
use App\Domain\Reservations\HoldManager;
use App\Domain\Reservations\TripRequest;
use App\Models\Location;
use App\Models\VehicleClass;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$_, $classId, $session] = $argv;
$office = Place::location(Location::firstWhere('code', 'office'));
$trip = TripRequest::fromLocal(VehicleClass::findOrFail($classId), '2030-06-12 10:00', '2030-06-15 10:00', $office, $office);

try {
    app(HoldManager::class)->place($trip, $session);
    echo 'WON';
} catch (ValidationException) {
    echo 'LOST';
}
