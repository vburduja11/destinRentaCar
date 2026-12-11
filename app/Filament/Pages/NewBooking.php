<?php

namespace App\Filament\Pages;

use App\Domain\Delivery\Place;
use App\Domain\Drivers\DriverChecks;
use App\Domain\Input\Emails;
use App\Domain\Input\Names;
use App\Domain\Input\Phone;
use App\Domain\Input\PostalCode;
use App\Domain\Manage\PayLinks;
use App\Domain\Payments\Renter;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Pricing\Quote;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\TripRequest;
use App\Domain\Reservations\TripRules;
use App\Domain\Site\SiteCatalog;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Models\Addon;
use App\Models\Location;
use App\Models\User;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Figma A04 "New booking — price check & pay" (380:2199): a phone or walk-in booking in five steps,
 * priced by the same rules as online. It is kept as "Awaiting payment" until paid in full, on this iPad
 * or by the pay link (no SMS at launch: links go by email).
 */
class NewBooking extends Page
{
    use ShowsGatewayErrors;

    protected static ?string $slug = 'new-booking';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'New booking';

    protected string $view = 'filament.reservations.new';

    public const STEPS = [1 => 'Dates & places', 2 => 'Car', 3 => 'Extras', 4 => 'Drivers', 5 => 'Price check & pay'];

    public int $step = 1;

    public string $pickupAt = '';

    public string $returnAt = '';

    public string $pickupPlace = 'office';

    public string $returnPlace = 'office';

    public string $zip = '';

    public string $address = '';

    public ?int $classId = null;

    /** @var array<int, int> addon id => quantity */
    public array $addons = [];

    /** @var array{name: string, email: string, phone: string} */
    public array $renter = ['name' => '', 'email' => '', 'phone' => ''];

    public string $source = 'phone';

    public string $payBy = 'ipad';

    /** Same name, email and phone checks as the website (fix/input-validation), after trimming and tidying. */
    private function checkRenter(): void
    {
        $this->renter['name'] = Names::clean($this->renter['name']);
        $this->renter['email'] = Emails::normalise($this->renter['email']);
        $this->renter['phone'] = trim($this->renter['phone']);
        [$rules, $messages, $names] = app(DriverChecks::class)
            ->rules(['name' => 'renter.name', 'email' => 'renter.email', 'phone' => 'renter.phone'], now(), now());
        $this->validate($rules, $messages, $names);
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.edit') ?? false;
    }

    public function mount(): void
    {
        $start = LocalTime::now()->addDay()->setTime(10, 0);
        $this->pickupAt = $start->format('Y-m-d\TH:i');
        $this->returnAt = $start->addDays(3)->format('Y-m-d\TH:i');
    }

    public function getSubheading(): string
    {
        return 'Phone or walk-in. Step '.$this->step.' of 5: '.match ($this->step) {
            1 => 'when and where.',
            2 => 'pick the car.',
            3 => 'add extras.',
            4 => 'who is renting.',
            default => 'check the price, then take payment.',
        };
    }

    /** @return list<array{code: string, title: string}> */
    public function places(): array
    {
        return array_map(fn (array $o) => ['code' => $o['code'], 'title' => $o['code'] === 'office' ? 'Our office' : $o['title']], app(SiteCatalog::class)->placeOptions());
    }

    /** @return Collection<int, array{class: VehicleClass, free: int}> */
    public function classes(): Collection
    {
        [$from, $to] = [LocalTime::toUtc($this->local($this->pickupAt)), LocalTime::toUtc($this->local($this->returnAt))];

        return app(SiteCatalog::class)->classes()->filter(fn (VehicleClass $c) => $c->daily_rate_cents !== null)
            ->map(fn (VehicleClass $c) => ['class' => $c, 'free' => app(AvailabilityService::class)->availableUnits($c, $from, $to)])->values();
    }

    /** @return Collection<int, Addon> */
    public function extras(): Collection
    {
        // Same list as the website: an extra without a price yet shows "Price to be confirmed" and adds no charge.
        return Addon::query()->where('is_active', true)->orderBy('sort')->get()->toBase();
    }

    public function chosen(): ?VehicleClass
    {
        return $this->classId !== null ? VehicleClass::query()->find($this->classId) : null;
    }

    public function quote(): ?Quote
    {
        $trip = $this->trip();

        return $trip !== null ? app(PriceQuote::class)->for($trip) : null;
    }

    public function next(): void
    {
        $this->resetErrorBag();
        match ($this->step) {
            1 => $this->checkTrip(),
            2 => $this->classId === null ? $this->addError('classId', 'Pick a car.') : null,
            4 => $this->checkRenter(),
            default => null,
        };
        if ($this->getErrorBag()->isEmpty()) {
            $this->step = min(5, $this->step + 1);
        }
    }

    public function goTo(int $step): void
    {
        $this->step = max(1, min($step, $this->step));
    }

    public function setQty(int $addonId, int $qty): void
    {
        $qty = max(0, min(9, $qty));
        if ($qty === 0) {
            unset($this->addons[$addonId]);
        } else {
            $this->addons[$addonId] = $qty;
        }
    }

    /** Book it (the car is kept, "Awaiting payment"), then take payment here or email the pay link. */
    public function book(PhoneBookings $bookings, PayLinks $links): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('reservations.edit'), 403);
        $trip = $this->trip();
        $quote = $this->quote();
        if ($trip === null || $quote === null) {
            $this->step = 1;

            return;
        }
        if (! $quote->isComplete()) {
            $this->addError('book', 'This trip cannot be priced yet: '.implode(', ', $quote->missing).' has no value. Set it in Settings first.');

            return;
        }
        try {
            $r = $bookings->book($trip, new Renter($this->renter['name'], $this->renter['email'], Phone::toE164($this->renter['phone']) ?? $this->renter['phone']), $user, $this->source);
        } catch (ValidationException $e) {
            $this->addError('book', (string) collect($e->errors())->flatten()->first());

            return;
        }
        if ($this->payBy === 'link') {
            $links->send($r, $user);
            $this->redirect(ReservationWorkspace::getUrl(['number' => $r->number]));

            return;
        }
        $this->redirect(ReservationWorkspace::getUrl(['number' => $r->number, 'pay' => 1]));
    }

    private function checkTrip(): void
    {
        if ($this->pickupPlace === 'custom' && ! PostalCode::valid($this->zip)) {
            $this->addError('zip', 'Enter the 5-digit ZIP of the delivery address.');

            return;
        }
        $class = $this->chosen() ?? VehicleClass::query()->whereNotNull('daily_rate_cents')->first();
        $trip = $class ? $this->tripFor($class) : null;
        if ($trip === null) {
            $this->addError('pickupAt', 'Check the dates.');

            return;
        }
        try {
            app(TripRules::class)->check($trip);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(match ($field) {
                    'return_at' => 'returnAt', 'pickup_place', 'return_place' => 'pickupPlace', default => 'pickupAt'
                }, $messages[0]);
            }
        }
    }

    private function trip(): ?TripRequest
    {
        $class = $this->chosen();

        return $class !== null ? $this->tripFor($class) : null;
    }

    private function tripFor(VehicleClass $class): ?TripRequest
    {
        if (strtotime($this->pickupAt) === false || strtotime($this->returnAt) === false) {
            return null;
        }
        $pickup = $this->place($this->pickupPlace);

        return TripRequest::fromLocal($class, $this->local($this->pickupAt), $this->local($this->returnAt), $pickup,
            $this->returnPlace === $this->pickupPlace ? $pickup : $this->place($this->returnPlace), array_map('intval', $this->addons));
    }

    private function place(string $code): Place
    {
        $location = $code === 'custom' ? null : Location::query()->where('code', $code)->first();

        return $location !== null ? Place::location($location) : Place::address($this->zip, $this->address !== '' ? $this->address : null);
    }

    private function local(string $value): string
    {
        return str_replace('T', ' ', $value);
    }
}
