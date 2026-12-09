<?php

namespace App\Console\Commands;

use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Settings\Policy;
use App\Models\Driver;
use App\Models\LicenseImage;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Spec §11 retention: license photos go N days after the trip ends (rule 21), abandoned online drafts after 7 days.
 * The view log stays. Runs daily.
 */
class PurgeLicenseImages extends Command
{
    protected $signature = 'licenses:purge';

    protected $description = 'Delete license photos past retention and abandoned driver drafts';

    public const DRAFT_DAYS = 7;

    public function handle(LicenseImageStore $store, Policy $policy): int
    {
        $days = $policy->get('drivers.license_retention_days');
        $days = is_int($days) && $days > 0 ? $days : 30;
        $ended = [ReservationStatus::Returned->value, ReservationStatus::Closed->value, ReservationStatus::Cancelled->value, ReservationStatus::NoShow->value];

        // Every trip the driver is on has ended more than N days ago.
        $images = LicenseImage::query()->whereHas('driver', function (Builder $driver) use ($ended, $days) {
            $driver->whereHas('reservations')
                ->whereDoesntHave('reservations', fn (Builder $r) => $r->whereNotIn('status', $ended)->orWhere('return_at', '>', now()->subDays($days)));
        })->get();
        foreach ($images as $image) {
            $store->delete($image);
        }

        $drafts = Driver::query()->where('status', DriverStatus::Draft)->where('created_at', '<', now()->subDays(self::DRAFT_DAYS))->with('images')->get();
        foreach ($drafts as $draft) {
            foreach ($draft->images as $image) {
                $store->delete($image);
            }
            $draft->forceDelete();
        }

        $this->info("Deleted {$images->count()} license photos and {$drafts->count()} abandoned drafts.");

        return self::SUCCESS;
    }
}
