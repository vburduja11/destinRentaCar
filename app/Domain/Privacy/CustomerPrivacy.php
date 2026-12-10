<?php

namespace App\Domain\Privacy;

use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Notion I8 customer data request, Owner only: a copy of what we hold (masked to the last 4 like everywhere
 * else), or anonymise the person while keeping the bookings, payments and agreements the law requires.
 */
final class CustomerPrivacy
{
    public function __construct(private readonly LicenseImageStore $images) {}

    /** @return array<string, mixed> */
    public function export(Customer $c, User $by): array
    {
        activity()->performedOn($c)->causedBy($by)->log('Customer data exported');
        $drivers = $this->drivers($c);

        return [
            'exported_at' => LocalTime::format(now(), 'Y-m-d H:i T'),
            'customer' => ['name' => $c->name, 'email' => $c->email, 'phone' => $c->phone, 'since' => $c->created_at?->toDateString()],
            'drivers' => $drivers->map(fn (Driver $d) => [
                'name' => $d->name, 'email' => $d->email, 'phone' => $d->phone, 'date_of_birth' => $d->maskedDob(),
                'license_number' => $d->maskedLicense(), 'license_state' => $d->license_state, 'license_expires' => $d->license_expires->toDateString(),
                'insurer' => $d->insurer, 'policy_number' => $d->maskedPolicy(), 'status' => $d->status->value,
                'photos_on_file' => $d->images()->count(),
            ])->values()->all(),
            'bookings' => $c->reservations()->with('vehicleClass')->orderBy('pickup_at')->get()->map(fn ($r) => [
                'number' => $r->number, 'status' => $r->status->label(), 'car' => $r->vehicleClass->displayName(),
                'pickup' => LocalTime::format($r->pickup_at, 'Y-m-d H:i'), 'return' => LocalTime::format($r->return_at, 'Y-m-d H:i'),
                'total' => number_format($r->total_cents / 100, 2, '.', ''),
                'payments' => $r->payments()->get()->map(fn ($p) => [
                    'amount' => number_format($p->amount_cents / 100, 2, '.', ''), 'status' => $p->status->value,
                    'card' => $p->card_last4 ? trim($p->card_brand.' •••• '.$p->card_last4) : null, 'date' => $p->paid_at?->toDateString(),
                ])->all(),
            ])->all(),
            'emails' => EmailLog::query()->whereIn('reservation_id', $c->reservations()->pluck('id'))->orderBy('id')->get()
                ->map(fn (EmailLog $e) => ['subject' => $e->subject, 'to' => $e->to, 'sent' => LocalTime::format($e->created_at, 'Y-m-d H:i')])->all(),
        ];
    }

    public function anonymise(Customer $c, User $by): void
    {
        $active = [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned];
        if ($c->reservations()->whereIn('status', $active)->exists()) {
            throw ValidationException::withMessages(['customer' => 'This customer has a booking that is not closed yet. Close or cancel it first.']);
        }

        DB::transaction(function () use ($c, $by) {
            foreach ($this->drivers($c) as $d) {
                foreach ($d->images as $image) {
                    $this->images->delete($image);
                }
                $d->forceFill([
                    'name' => 'Anonymised driver', 'email' => null, 'phone' => null, 'address' => null,
                    'dob' => '1900-01-01', 'license_number' => 'ANON-'.$d->id, 'insurer' => null, 'policy_number' => null, 'review_reason' => null,
                ])->save();
            }
            // The stored copies of emails held the name and address; keep the record that one was sent.
            EmailLog::query()->whereIn('reservation_id', $c->reservations()->pluck('id'))
                ->update(['to' => 'anonymised', 'html' => '<p>Removed on a customer data request.</p>']);
            $c->forceFill(['name' => 'Anonymised customer', 'email' => 'customer-'.$c->id.'@anonymised.invalid', 'phone' => null, 'stripe_customer_id' => null])->save();
            activity()->performedOn($c)->causedBy($by)->log('Customer anonymised on a data request (bookings and payments kept)');
        });
    }

    /** @return Collection<int, Driver> */
    private function drivers(Customer $c): Collection
    {
        $onBookings = DB::table('reservation_drivers')->whereIn('reservation_id', $c->reservations()->pluck('id'))->pluck('driver_id');

        return Driver::query()->with('images')->where('customer_id', $c->id)->orWhereIn('id', $onBookings)->get();
    }
}
