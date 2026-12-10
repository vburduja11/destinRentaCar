<?php

namespace App\Livewire\Manage;

use App\Domain\Agreements\AgreementSigning;
use App\Domain\Deposits\DepositPlanner;
use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\RefundStatus;
use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\Cancellation;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Manage\DropOff;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\SavedCard;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Models\AirportHandoff;
use App\Support\LocalTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Figma 334:1057 "02 Booking dashboard" (mobile 337:841). */
#[Layout('site.manage-layout')]
#[Title('My booking')]
class Dashboard extends Component
{
    use LoadsBooking;

    public function mount(string $number): void
    {
        $this->number = $number;
    }

    public function droppedOff(DropOff $dropOff): void
    {
        $dropOff->mark($this->booking());
        session()->flash('manage.notice', 'Thank you. We will check the car and then release your deposit hold.');
    }

    public function render(BookingChanges $changes, Cancellation $cancellation, DropOff $dropOff, DepositPlanner $planner, Deposits $deposits, AgreementSigning $signing, Policy $policy): View
    {
        $r = $this->booking();
        $agreement = $r->agreements()->latest('id')->first();

        $history = collect();
        foreach ($r->payments()->where('status', PaymentStatus::Succeeded)->where('purpose', '!=', 'deposit')->oldest('id')->get() as $p) {
            $history->push(['icon' => $p->purpose === 'change' ? 'calendar' : 'card', 'title' => $p->purpose === 'booking' ? 'Rental paid' : $p->purposeLabel(), 'meta' => LocalTime::format($p->paid_at ?? $p->created_at, 'M j, Y').($p->card_last4 ? ' · '.ucfirst((string) $p->card_brand).' ending '.$p->card_last4 : ''), 'cents' => $p->amount_cents]);
        }
        foreach ($r->refunds()->whereIn('status', [RefundStatus::Pending, RefundStatus::Succeeded])->oldest('id')->get() as $refund) {
            $history->push(['icon' => 'receipt', 'title' => 'Refund', 'meta' => LocalTime::format($refund->created_at, 'M j, Y').' · '.$refund->status->label(), 'cents' => -$refund->amount_cents]);
        }

        return view('livewire.manage.dashboard', [
            'r' => $r,
            'business' => app(BusinessIdentity::class),
            'canChange' => $changes->canChange($r),
            'cancel' => $cancellation->quote($r),
            'drivers' => $r->drivers()->get(),
            'extras' => $r->addons()->with('addon')->get(),
            'history' => $history,
            'balance' => $r->balanceCents(),
            'deposit' => $deposits->current($r),
            'depositCents' => $planner->amountFor($r),
            'card' => SavedCard::for($r),
            'agreement' => $agreement,
            'agreementUrl' => $agreement !== null && ! $agreement->isSigned() && $signing->signsOnline($r) ? URL::signedRoute('booking.agreement', $r->number) : null,
            'canDropOff' => $dropOff->canMark($r),
            'airportReturn' => $dropOff->isAirportReturn($r),
            'documents' => array_map(fn (string $k) => DocumentKind::from($k), array_keys(app(Documents::class)->forRenter($r))),
            'handoff' => AirportHandoff::query()->firstWhere('reservation_id', $r->id),
            'driverFee' => $policy->get('drivers.additional_driver_fee_cents'),
            'driverPer' => $policy->get('drivers.additional_driver_fee_per'),
            'addonPricing' => $policy->get('booking.addon_pricing'),
            'pending' => $r->changes()->where('status', ChangeStatus::Requested)->exists(),
        ]);
    }
}
