<?php

namespace App\Console\Commands;

use App\Models\AirportHandoff;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Database\Seeders\DemoBookingsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Local only: (re)creates the fictional demo bookings. --fresh first removes every booking and its records. */
class DemoBookings extends Command
{
    protected $signature = 'demo:bookings {--fresh : Remove all bookings, customers and their drivers first}';

    protected $description = 'Seed fictional demo bookings (local only)';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Demo bookings are for local only.');

            return self::FAILURE;
        }
        if ($this->option('fresh')) {
            DB::transaction(function () {
                foreach (Reservation::query()->get() as $r) {
                    $drivers = $r->drivers()->pluck('drivers.id');
                    foreach ($r->inspections as $i) {
                        $i->photos()->delete();
                        $i->damages()->delete();
                        $i->delete();
                    }
                    foreach (Document::query()->where('reservation_id', $r->id)->get() as $doc) {
                        Storage::disk('documents')->delete($doc->path);
                        $doc->delete();
                    }
                    EmailLog::query()->where('reservation_id', $r->id)->delete();
                    AirportHandoff::query()->where('reservation_id', $r->id)->delete();
                    $r->refunds()->delete();
                    $r->deposits()->delete();
                    $r->agreements()->delete();
                    $r->lines()->delete();
                    Payment::query()->where('reservation_id', $r->id)->delete();
                    $r->changes()->delete();
                    $r->drivers()->detach();
                    $r->addons()->delete();
                    DB::table('activity_log')->where('subject_type', Reservation::class)->where('subject_id', $r->id)->delete();
                    $r->delete();
                    foreach (Driver::query()->whereIn('id', $drivers)->get() as $d) {
                        $d->images()->delete();
                        $d->delete();
                    }
                }
                ReservationHold::query()->whereNotNull('converted_at')->delete();
                Customer::query()->whereDoesntHave('reservations')->delete();
            });
            $this->info('Removed the old bookings.');
        }

        $this->call('db:seed', ['--class' => DemoBookingsSeeder::class, '--force' => true]);
        $this->info(Reservation::query()->count().' bookings.');

        return self::SUCCESS;
    }
}
