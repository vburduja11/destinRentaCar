<?php

namespace App\Livewire\Manage;

use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\ChangeQuote;
use App\Domain\Payments\SavedCard;
use App\Domain\Reservations\ReservationStatus;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Livewire\Manage\Concerns\SavesChanges;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Figma 336:404 "03 Change dates & extend" (mobile 337:1729, extend sheet 337:1038).
 *
 * @property-read ChangeQuote|null $quote
 */
#[Layout('site.manage-layout')]
#[Title('Change your dates')]
class ChangeDates extends Component
{
    use LoadsBooking, SavesChanges;
    use ShowsGatewayErrors;

    #[Url(except: false)]
    public bool $extend = false;

    public string $pickupAt = '';

    public string $returnAt = '';

    public function mount(string $number): void
    {
        $this->number = $number;
        $r = $this->booking();
        if (! app(BookingChanges::class)->canChange($r)) {
            $this->redirectRoute('manage.dashboard', $number);

            return;
        }
        $this->extend = $this->extend || $r->status === ReservationStatus::CheckedOut;
        $this->pickupAt = LocalTime::fromUtc($r->pickup_at)->format('Y-m-d\TH:i');
        $this->returnAt = LocalTime::fromUtc($r->return_at)->format('Y-m-d\TH:i');
    }

    public function quickExtend(int $days): void
    {
        $base = LocalTime::fromUtc($this->booking()->return_at);
        $this->returnAt = $base->addDays(max(1, min(30, $days)))->format('Y-m-d\TH:i');
        $this->resetErrorBag();
        unset($this->quote);
    }

    public function updated(): void
    {
        $this->resetErrorBag();
        unset($this->quote);
    }

    #[Computed]
    public function quote(): ?ChangeQuote
    {
        try {
            $pickup = CarbonImmutable::instance(LocalTime::toUtc(str_replace('T', ' ', $this->pickupAt)));
            $return = CarbonImmutable::instance(LocalTime::toUtc(str_replace('T', ' ', $this->returnAt)));
        } catch (\Throwable) {
            return null;
        }
        $r = $this->booking();
        if ($pickup->equalTo($r->pickup_at) && $return->equalTo($r->return_at)) {
            return null;
        }

        return app(BookingChanges::class)->quoteDates($r, $pickup, $return);
    }

    public function save(): void
    {
        $quote = $this->quote;
        if ($quote === null) {
            $this->addError('change', 'Pick new dates first.');

            return;
        }
        $this->saveChange($quote);
    }

    public function render(BookingChanges $changes): View
    {
        $r = $this->booking();

        return view('livewire.manage.dates', [
            'r' => $r,
            'started' => $r->status === ReservationStatus::CheckedOut,
            'instant' => $changes->instant(),
            'card' => SavedCard::for($r),
        ])->title($this->extend ? 'Extend your rental' : 'Change your dates');
    }
}
