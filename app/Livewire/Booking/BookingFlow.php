<?php

namespace App\Livewire\Booking;

use App\Domain\Delivery\DeliveryFeeCalculator;
use App\Domain\Delivery\Place;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Drivers\MinimumAge;
use App\Domain\Fleet\WebpImageStore;
use App\Domain\Payments\Checkout;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Payments\Renter;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Pricing\Quote;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\HoldManager;
use App\Domain\Reservations\PhoneHandoff;
use App\Domain\Reservations\TripRequest;
use App\Domain\Reservations\TripRules;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Site\FaqCatalog;
use App\Domain\Site\SiteCatalog;
use App\Http\Controllers\Payments\BookingController;
use App\Http\Controllers\Site\HomeController;
use App\Livewire\Concerns\ClearsPhotoErrors;
use App\Models\Addon;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Payment;
use App\Models\ReservationHold;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Stripe\Exception\ApiErrorException;

/**
 * Booking steps 2–6 of 8: vehicle, extras, drivers, review, payment (Figma page 3:8 desktop, 159:177 mobile).
 * Step 1 "Trip" is the search on the homepage. Payment (6–8) comes with checkout.
 *
 * Every rule goes through TripRules, every price through PriceQuote, every car and extra through
 * AvailabilityService, and the car is held with HoldManager as soon as it is chosen.
 *
 * @property-read Collection<int, array{class: VehicleClass, free: int, rental: int}> $results
 * @property-read array<string, list<string>> $tripErrors
 * @property-read Collection<int, array{addon: Addon, free: int|null, qty: int, max: int|null}> $extras
 * @property-read Quote|null $quote
 */
#[Layout('site.booking-layout')]
class BookingFlow extends Component
{
    use ClearsPhotoErrors;
    use WithFileUploads;

    /** @var array<string, string> step key => label, in order. Numbers in the stepper start at 2. */
    public const STEPS = ['vehicle' => 'Vehicle', 'extras' => 'Extras', 'drivers' => 'Drivers', 'review' => 'Review', 'payment' => 'Payment'];

    public const TOTAL_STEPS = 8;

    #[Url(as: 'pickup', except: '')]
    public string $pickupAt = '';

    #[Url(as: 'return', except: '')]
    public string $returnAt = '';

    #[Url(as: 'pickup_place', except: '')]
    public string $pickupPlace = '';

    #[Url(as: 'return_place', except: '')]
    public string $returnPlace = '';

    #[Url(as: 'class', except: '')]
    public string $preferred = '';

    #[Url(except: '')]
    public string $type = '';

    /** The renter's own spot (place "custom"): ZIP prices the delivery ring, address tells the driver where. */
    #[Url(except: '')]
    public string $zip = '';

    #[Url(as: 'address', except: '')]
    public string $spot = '';

    /** Results filters (QA BUG-13): most per day in cents, fewest seats, features (comma list). */
    #[Url(as: 'max_price', except: '')]
    public string $maxPrice = '';

    #[Url(except: '')]
    public string $seats = '';

    #[Url(except: '')]
    public string $features = '';

    public string $sort = 'price';

    public string $step = 'vehicle';

    public string $direction = 'forward';

    public ?string $chosen = null;

    /** @var array<int, int> addon id => quantity */
    public array $addons = [];

    public int $additionalDrivers = 0;

    /** @var array{name: string, email: string, phone: string, dob: string, address: string, insurer: string, policy: string} */
    public array $renter = ['name' => '', 'email' => '', 'phone' => '', 'dob' => '', 'address' => '', 'insurer' => '', 'policy' => ''];

    /** @var array{number: string, state: string, issued: string, expires: string} */
    public array $license = ['number' => '', 'state' => '', 'issued' => '', 'expires' => ''];

    public bool $consent = false;

    /** Honeypot (Notion I8): bots fill every field; people never see this one. */
    public string $website = '';

    /** Rate limits per visitor (Notion I8): car holds and payment starts in 10 minutes. */
    public const HOLD_LIMIT = 30;

    public const PAY_LIMIT = 10;

    /** Photos on their way in (Livewire temporary uploads); stored as encrypted WebP when the step is saved. */
    public ?TemporaryUploadedFile $licensePhoto = null;

    public ?TemporaryUploadedFile $insurancePhoto = null;

    /** The renter, saved encrypted as a draft driver once the drivers step passes (public id). */
    public ?string $driverId = null;

    /** @var array{terms: bool, card: bool, same: bool} */
    public array $agree = ['terms' => false, 'card' => false, 'same' => false];

    public ?string $holdToken = null;

    /** False while the owner still has a price to set: the trip can be planned but not booked online. */
    public bool $bookable = true;

    /** The booking PaymentIntent for the current hold; its client secret goes to Stripe.js. */
    public ?string $paymentIntentId = null;

    public ?string $clientSecret = null;

    public function mount(): void
    {
        $default = HomeController::defaultSearch();
        $this->pickupAt = $this->normalise($this->pickupAt) ?? $default['pickup']->format('Y-m-d\TH:i');
        $this->returnAt = $this->normalise($this->returnAt) ?? $default['return']->format('Y-m-d\TH:i');
        $codes = array_column(app(SiteCatalog::class)->placeOptions(), 'code');
        $first = $codes[0] ?? 'office';
        $this->pickupPlace = in_array($this->pickupPlace, $codes, true) ? $this->pickupPlace : $first;
        $this->returnPlace = in_array($this->returnPlace, $codes, true) ? $this->returnPlace : $this->pickupPlace;
        $this->pickUpFromComputer();
    }

    /** Opened from the "Continue on your phone" QR code: the same held car, at the drivers step. */
    private function pickUpFromComputer(): void
    {
        $token = session()->pull(PhoneHandoff::SESSION_KEY);
        $hold = is_string($token) ? ReservationHold::query()->active()->with('vehicleClass', 'addons')->where('token', $token)->first() : null;
        if ($hold === null || $hold->vehicleClass === null) {
            return;
        }
        $this->holdToken = $hold->token;
        $this->chosen = $hold->vehicleClass->slug;
        $this->addons = $hold->addons->mapWithKeys(fn ($a) => [(int) $a->addon_id => (int) $a->quantity])->all();
        $this->additionalDrivers = (int) (((array) $hold->trip)['additional_drivers'] ?? 0);
        $this->step = 'drivers';
    }

    /** The signed link in the QR code (15 minutes), or null before a car is held. */
    public function phoneLink(): ?string
    {
        $hold = $this->hold();

        return $hold === null ? null : app(PhoneHandoff::class)->link($hold);
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['pickupAt', 'returnAt', 'pickupPlace', 'returnPlace', 'zip', 'spot'], true)) {
            unset($this->results, $this->tripErrors);
            if ($this->chosen !== null && $this->step !== 'vehicle') {
                $this->syncHold();
            }
        }
    }

    // ── Step 2: vehicle ─────────────────────────────────────────────────────

    /**
     * Classes for the chosen dates and places, with how many are free and the rental price.
     *
     * @return Collection<int, array{class: VehicleClass, free: int, rental: int}>
     */
    #[Computed]
    public function results(): Collection
    {
        // A missing or out-of-area ZIP only blocks choosing a car: the rental prices still show.
        if (array_diff_key($this->tripErrors, ['zip' => true, 'spot' => true]) !== []) {
            return collect();
        }
        $availability = app(AvailabilityService::class);
        $prices = app(PriceQuote::class);

        $rows = app(SiteCatalog::class)->classes()
            ->filter(fn (VehicleClass $c) => $c->daily_rate_cents !== null)
            ->map(function (VehicleClass $c) use ($availability, $prices) {
                $trip = $this->tripFor($c, withExtras: false);

                return [
                    'class' => $c,
                    'free' => $availability->availableUnits($c, $trip->pickupAt, $trip->returnAt, $this->hold()?->id),
                    'rental' => $prices->rentalLine($trip)->amountCents,
                ];
            });

        return match ($this->sort) {
            'price_desc' => $rows->sortByDesc('rental')->values(),
            'seats' => $rows->sortByDesc(fn ($r) => $r['class']->seats ?? 0)->values(),
            default => $rows->sortBy('rental')->values(),
        };
    }

    /**
     * The results after the type chips and the filters.
     *
     * @return Collection<int, array{class: VehicleClass, free: int, rental: int}>
     */
    public function shown(): Collection
    {
        $features = $this->featureList();

        return $this->results->filter(function (array $r) use ($features) {
            $c = $r['class'];

            return ($this->type === '' || $c->category->value === $this->type)
                && ($this->maxPrice === '' || (int) $c->daily_rate_cents <= (int) $this->maxPrice)
                && ($this->seats === '' || (int) $c->seats >= (int) $this->seats)
                && (! in_array('electric', $features, true) || $c->fuel_type === 'Electric')
                && (! in_array('doors4', $features, true) || (int) $c->doors >= 4);
        })->values();
    }

    /**
     * Only filters that narrow this fleet: price ceilings rounded up to $50, seat steps and features some cars have.
     *
     * @return array{price: array<int, string>, seats: array<int, string>, features: array<string, string>}
     */
    public function filterOptions(): array
    {
        $classes = $this->results->pluck('class');
        $price = $classes->map(fn (VehicleClass $c) => (int) (ceil((int) $c->daily_rate_cents / 5000) * 5000))->unique()->sort()->values();
        $seats = collect([5, 7, 10])->filter(fn (int $n) => $classes->contains(fn ($c) => (int) $c->seats >= $n) && $classes->contains(fn ($c) => (int) $c->seats < $n));
        $features = array_filter([
            'electric' => $classes->contains(fn ($c) => $c->fuel_type === 'Electric') && $classes->contains(fn ($c) => $c->fuel_type !== 'Electric') ? 'Electric' : null,
            'doors4' => $classes->contains(fn ($c) => (int) $c->doors >= 4) && $classes->contains(fn ($c) => (int) $c->doors < 4) ? '4+ doors' : null,
        ]);

        return [
            'price' => $price->count() > 1 ? $price->mapWithKeys(fn (int $c) => [$c => 'Up to '.Money::format($c, true).'/day'])->all() : [],
            'seats' => $seats->mapWithKeys(fn (int $n) => [$n => $n.'+ seats'])->all(),
            'features' => $features,
        ];
    }

    public function toggleFeature(string $key): void
    {
        $list = $this->featureList();
        $list = in_array($key, $list, true) ? array_diff($list, [$key]) : [...$list, $key];
        $this->features = implode(',', array_values(array_intersect(['electric', 'doors4'], $list)));
    }

    public function clearFilters(): void
    {
        $this->reset('maxPrice', 'seats', 'features', 'type');
    }

    /** @return list<string> */
    private function featureList(): array
    {
        return array_values(array_filter(explode(',', $this->features)));
    }

    /** @return array<string, list<string>> date and place problems for the search bar */
    #[Computed]
    public function tripErrors(): array
    {
        $class = app(SiteCatalog::class)->classes()->first();
        if ($class === null) {
            return [];
        }
        try {
            app(TripRules::class)->check($this->tripFor($class, withExtras: false));
        } catch (ValidationException $e) {
            return $e->errors();
        } catch (\Throwable) {
            return ['pickup_at' => ['Pick a pickup and return date.']];
        }

        return $this->spotErrors();
    }

    /** @return array<string, list<string>> ZIP and address problems when the car comes to the renter's own spot */
    private function spotErrors(): array
    {
        if ($this->pickupPlace !== 'custom' && $this->returnPlace !== 'custom') {
            return [];
        }
        $zip = trim($this->zip);
        if (preg_match('/^\d{5}$/', $zip) !== 1) {
            return ['zip' => ['Enter the 5-digit ZIP code where we bring the car.']];
        }
        try {
            app(DeliveryFeeCalculator::class)->zoneFor($zip);
        } catch (ValidationException $e) {
            return ['zip' => [(string) collect($e->errors())->flatten()->first()]];
        }

        return trim($this->spot) === '' ? ['spot' => ['Enter the street address or hotel where we bring the car.']] : [];
    }

    public function select(string $slug): void
    {
        $class = $this->classBySlug($slug);
        if ($class === null || $this->tripErrors !== []) {
            return;
        }
        $key = 'booking-hold:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::HOLD_LIMIT)) {
            $this->addError('hold', 'Too many tries. Please wait a few minutes, or call us and we will book it for you.');

            return;
        }
        RateLimiter::hit($key, 600);
        $previous = $this->chosen;
        $this->chosen = $class->slug;
        if (! $this->syncHold()) {
            $this->chosen = $previous;

            return;
        }
        $this->go('extras');
    }

    // ── Step 3: extras ──────────────────────────────────────────────────────

    /** @return Collection<int, array{addon: Addon, free: int|null, qty: int, max: int|null}> */
    #[Computed]
    public function extras(): Collection
    {
        $availability = app(AvailabilityService::class);
        [$from, $to] = $this->times();
        $holdId = $this->hold()?->id;

        return Addon::query()->where('is_active', true)->where('shown_online', true)->orderBy('sort')->get()
            ->map(function (Addon $a) use ($availability, $from, $to, $holdId) {
                $free = $availability->availableAddonUnits($a, $from, $to, $holdId);
                $caps = array_filter([$free, $a->max_per_reservation], fn ($v) => $v !== null);

                return ['addon' => $a, 'free' => $free, 'qty' => (int) ($this->addons[$a->id] ?? 0), 'max' => $caps === [] ? null : min($caps)];
            });
    }

    public function addExtra(int $id): void
    {
        $row = $this->extras->firstWhere('addon.id', $id);
        if ($row === null || ($row['max'] !== null && $row['qty'] >= $row['max'])) {
            return;
        }
        $this->changeExtra($id, $row['qty'] + 1);
    }

    public function removeExtra(int $id): void
    {
        $this->changeExtra($id, max(0, (int) ($this->addons[$id] ?? 0) - 1));
    }

    private function changeExtra(int $id, int $qty): void
    {
        $before = $this->addons;
        $qty > 0 ? $this->addons[$id] = $qty : $this->addons = array_diff_key($this->addons, [$id => 0]);
        if (! $this->syncHold()) {
            $this->addons = $before;
        }
        unset($this->extras);
    }

    // ── Step 4: drivers ─────────────────────────────────────────────────────

    public function addDriver(): void
    {
        $max = $this->policy('drivers.max_additional_drivers');
        if (is_int($max) && $this->additionalDrivers >= $max) {
            return;
        }
        $this->additionalDrivers++;
        if (! $this->syncHold()) {
            $this->additionalDrivers--;
        }
    }

    public function removeDriver(): void
    {
        $this->additionalDrivers = max(0, $this->additionalDrivers - 1);
        $this->syncHold();
    }

    private function validateDrivers(): void
    {
        $pickup = CarbonImmutable::instance(LocalTime::toUtc($this->pickupAt));
        $return = LocalTime::fromUtc(LocalTime::toUtc($this->returnAt))->toDateString();

        // Only real photos the server can read (WebpImageStore::TYPES); re-encoded as WebP when saved.
        $isPhoto = function (string $attribute, mixed $file, \Closure $fail): void {
            $path = $file instanceof TemporaryUploadedFile ? (string) $file->getRealPath() : '';
            if (! WebpImageStore::isAcceptedImage($path)) {
                $fail(WebpImageStore::MESSAGE);
            }
        };

        $this->withValidator(function (Validator $v) use ($pickup) {
            $v->after(function (Validator $v) use ($pickup) {
                if ($v->errors()->has('renter.dob')) {
                    return;
                }
                $message = app(MinimumAge::class)->check(CarbonImmutable::parse($this->renter['dob']), $pickup);
                if ($message !== null) {
                    $v->errors()->add('renter.dob', $message);
                }
            });
        })->validate([
            'renter.name' => ['required', 'string', 'max:120'],
            'renter.email' => ['required', 'email', 'max:160'],
            'renter.phone' => ['required', 'string', 'regex:/^[0-9 ()+.\-]{10,20}$/'],
            'renter.dob' => ['required', 'date', 'before:today'],
            'renter.address' => ['required', 'string', 'max:200'],
            'renter.insurer' => ['nullable', 'string', 'max:120'],
            'renter.policy' => ['nullable', 'string', 'max:60'],
            'license.number' => ['required', 'string', 'max:30'],
            'license.state' => ['required', 'string', 'max:60'],
            'license.issued' => ['nullable', 'date', 'before_or_equal:today'],
            'license.expires' => ['required', 'date', 'after:'.$return],
            'consent' => ['accepted'],
            'licensePhoto' => [$this->hasPhoto('license') ? 'nullable' : 'required', 'file', 'max:15360', $isPhoto],
            'insurancePhoto' => [$this->policy('drivers.insurance_card_required') === false || $this->hasPhoto('insurance') ? 'nullable' : 'required', 'file', 'max:15360', $isPhoto],
        ], [
            'licensePhoto.required' => 'Add a photo of your driver’s license.',
            'insurancePhoto.required' => 'Add a photo of your insurance card.',
            'licensePhoto.max' => 'That photo is over 15 MB. Try a smaller one.',
            'insurancePhoto.max' => 'That photo is over 15 MB. Try a smaller one.',
            'renter.phone.regex' => 'Enter a phone number with area code.',
            'renter.dob.before' => 'Enter your date of birth.',
            'license.expires.after' => 'The license must be valid until after the return.',
            'consent.accepted' => 'Please agree so our team can check your license.',
        ], [
            'renter.name' => 'legal name', 'renter.email' => 'email', 'renter.phone' => 'mobile phone',
            'renter.dob' => 'date of birth', 'renter.address' => 'home address',
            'license.number' => 'license number', 'license.state' => 'state or country', 'license.expires' => 'expiry date',
        ]);
    }

    public function driver(): ?Driver
    {
        return $this->driverId === null ? null : Driver::query()->with('images')->where('public_id', $this->driverId)->where('status', DriverStatus::Draft)->first();
    }

    public function hasPhoto(string $kind): bool
    {
        return $this->driver()?->image($kind) !== null;
    }

    /** Saves the renter (encrypted) as a draft driver with their photos. It becomes "Waiting for check" once paid. */
    private function saveDriver(): void
    {
        $values = [
            'name' => trim($this->renter['name']),
            'email' => strtolower(trim($this->renter['email'])),
            'phone' => trim($this->renter['phone']),
            'dob' => CarbonImmutable::parse($this->renter['dob'])->toDateString(),
            'address' => trim($this->renter['address']),
            'insurer' => trim($this->renter['insurer']) ?: null,
            'policy_number' => trim($this->renter['policy']) ?: null,
            'license_number' => trim($this->license['number']),
            'license_state' => $this->license['state'],
            'license_issued' => $this->normalise($this->license['issued']),
            'license_expires' => $this->license['expires'],
        ];
        $driver = $this->driver();
        if ($driver === null) {
            $driver = Driver::create($values + ['status' => DriverStatus::Draft]);
            $this->driverId = $driver->public_id;
        } else {
            $driver->update($values);
        }

        $store = app(LicenseImageStore::class);
        foreach (['license' => 'licensePhoto', 'insurance' => 'insurancePhoto'] as $kind => $property) {
            if ($this->{$property} instanceof TemporaryUploadedFile) {
                $store->store($driver, $kind, $this->{$property});
                $this->{$property} = null;
            }
        }
    }

    // ── Step 5: review ──────────────────────────────────────────────────────

    #[Computed]
    public function quote(): ?Quote
    {
        $class = $this->chosenClass();

        return $class === null ? null : app(PriceQuote::class)->for($this->tripFor($class));
    }

    public function pay(): void
    {
        $this->validate(
            ['agree.terms' => ['accepted'], 'agree.card' => ['accepted'], 'agree.same' => ['accepted']],
            ['accepted' => 'Please tick this to continue.'],
        );
        $key = 'booking-pay:'.request()->ip();
        if ($this->website !== '' || RateLimiter::tooManyAttempts($key, self::PAY_LIMIT)) {
            $this->addError('pay', 'Too many tries. Please wait a few minutes, or call us and we will book it for you.');

            return;
        }
        RateLimiter::hit($key, 600);
        if (! $this->bookable || $this->hold() === null) {
            $this->addError('pay', $this->notBookableMessage());

            return;
        }
        try {
            $intent = app(Checkout::class)->start($this->hold(), new Renter($this->renter['name'], $this->renter['email'], $this->renter['phone'] ?: null));
        } catch (ValidationException $e) {
            $this->addError('pay', collect($e->errors())->flatten()->first());

            return;
        } catch (ApiErrorException $e) {
            report($e);
            $this->addError('pay', 'We could not reach our payment provider. Your card has not been charged. Please try again in a moment.');

            return;
        }
        $this->paymentIntentId = $intent->id;
        $this->clientSecret = $intent->clientSecret;
        $this->go('payment');
    }

    // ── Step 6: payment ─────────────────────────────────────────────────────

    /**
     * Stripe.js says the card went through. Believe Stripe, not the browser: fetch the intent
     * server-side and book from that. The webhook does the same if this page is closed.
     */
    public function paid(): void
    {
        $payment = $this->paymentIntentId === null ? null : Payment::firstWhere('stripe_payment_intent_id', $this->paymentIntentId);
        if ($payment === null) {
            $this->addError('payment', 'Something went wrong. Please try again.');

            return;
        }
        $intent = app(PaymentGateway::class)->retrievePaymentIntent($this->paymentIntentId);
        $reservation = app(PaymentRecorder::class)->succeeded($intent);

        if ($reservation !== null) {
            $this->redirect(BookingController::afterPaymentUrl($reservation));

            return;
        }

        $this->addError('payment', match (true) {
            $payment->fresh()?->needs_refund === true => 'Your payment went through, but the car was taken after your hold ended. We will refund you in full and call you.',
            $intent->status === 'processing' => 'Your bank is still processing this payment. We will email you as soon as it is confirmed.',
            default => 'We have not received this payment yet. Please try again.',
        });
    }

    /** Debit cards: the deposit hold takes real money until it is released (Notion I6). */
    public function depositCents(): ?int
    {
        $cents = $this->policy('money.deposit_default_cents');

        return is_int($cents) ? $cents : null;
    }

    // ── Navigation ──────────────────────────────────────────────────────────

    public function next(): void
    {
        match ($this->step) {
            'vehicle' => $this->chosen !== null ? $this->go('extras') : $this->addError('vehicle', 'Choose a car to continue.'),
            'extras' => $this->go('drivers'),
            'drivers' => $this->afterDrivers(),
            'review' => $this->pay(),
            default => null,
        };
    }

    private function afterDrivers(): void
    {
        $this->validateDrivers();
        $this->saveDriver();
        if ($this->syncHold()) {
            $this->go('review');
        }
    }

    public function back(): void
    {
        $keys = array_keys(self::STEPS);
        $i = array_search($this->step, $keys, true);
        if ($i > 0) {
            $this->go($keys[$i - 1], 'back');
        }
    }

    public function edit(string $step): void
    {
        $keys = array_keys(self::STEPS);
        if (in_array($step, $keys, true) && array_search($step, $keys, true) < array_search($this->step, $keys, true)) {
            $this->go($step, 'back');
        }
    }

    public function recheck(): void
    {
        $this->holdToken = null;
        $this->syncHold();
    }

    private function go(string $step, string $direction = 'forward'): void
    {
        $this->resetErrorBag();
        $this->direction = $direction;
        $this->step = $step;
        $this->dispatch('step-changed');
    }

    // ── Holding the car ─────────────────────────────────────────────────────

    /** Place or move the hold for the current trip. Returns false (with errors shown) when it cannot. */
    private function syncHold(): bool
    {
        $class = $this->chosenClass();
        if ($class === null) {
            return true;
        }
        $hold = $this->hold();
        $holds = app(HoldManager::class);
        $this->resetErrorBag(['pickup_at', 'return_at', 'pickup_place', 'return_place', 'addons', 'additional_drivers', 'quote', 'hold']);

        try {
            $trip = $this->tripFor($class);
            $new = $hold !== null ? $holds->replace($hold, $trip) : $holds->place($trip, session()->getId());
            $this->holdToken = $new->token;
            if (($driver = $this->driver()) !== null) {
                $new->forceFill(['driver_id' => $driver->id])->save();
            }
            $this->bookable = true;
            unset($this->quote);
            $this->dispatch('total-changed', cents: $new->total_cents);

            return true;
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if (array_keys($errors) === ['quote']) {
                // The rules passed but the owner has a price to set: plan the trip, don't hold or sell it.
                if ($hold !== null) {
                    $holds->release($hold);
                }
                $this->holdToken = null;
                $this->bookable = false;
                if (! app(AvailabilityService::class)->fits($trip)) {
                    $this->addError('hold', 'Sorry, this car has just been taken for those dates. Try other dates or another car.');

                    return false;
                }
                unset($this->quote);

                return true;
            }
            foreach ($errors as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            return false;
        }
    }

    public function hold(): ?ReservationHold
    {
        return $this->holdToken === null ? null : ReservationHold::query()->active()->where('token', $this->holdToken)->first();
    }

    public function holdExpired(): bool
    {
        return $this->holdToken !== null && $this->hold() === null;
    }

    public function notBookableMessage(): string
    {
        $phone = app(BusinessIdentity::class)->phone();

        return 'This trip can’t be booked online yet.'.($phone ? " Call or text us at {$phone} and we will book it for you." : ' Please call us and we will book it for you.');
    }

    // ── Trip helpers ────────────────────────────────────────────────────────

    private function tripFor(VehicleClass $class, bool $withExtras = true): TripRequest
    {
        $pickup = $this->place($this->pickupPlace);
        $under25 = false;
        if ($withExtras && $this->renter['dob'] !== '' && strtotime($this->renter['dob']) !== false) {
            $under25 = MinimumAge::ageOn(CarbonImmutable::parse($this->renter['dob']), LocalTime::toUtc($this->pickupAt)) < 25;
        }

        return TripRequest::fromLocal(
            $class,
            str_replace('T', ' ', $this->pickupAt),
            str_replace('T', ' ', $this->returnAt),
            $pickup,
            $this->returnPlace === $this->pickupPlace ? $pickup : $this->place($this->returnPlace),
            $withExtras ? array_map('intval', $this->addons) : [],
            $withExtras ? $this->additionalDrivers : 0,
            $under25,
        );
    }

    private function place(string $code): Place
    {
        $location = $code === 'custom' ? null : Location::query()->where('code', $code)->first();

        return $location !== null ? Place::location($location) : Place::address($this->zip, trim($this->spot) ?: null);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function times(): array
    {
        return [CarbonImmutable::instance(LocalTime::toUtc($this->pickupAt)), CarbonImmutable::instance(LocalTime::toUtc($this->returnAt))];
    }

    public function chosenClass(): ?VehicleClass
    {
        return $this->chosen === null ? null : $this->classBySlug($this->chosen);
    }

    private function classBySlug(string $slug): ?VehicleClass
    {
        return app(SiteCatalog::class)->classes()->firstWhere('slug', $slug);
    }

    private function normalise(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->format('Y-m-d\TH:i');
        } catch (\Throwable) {
            return null;
        }
    }

    private function policy(string $key): mixed
    {
        return app(Policy::class)->get($key);
    }

    public function render(): View
    {
        $catalog = app(SiteCatalog::class);

        return view('livewire.booking.flow', [
            'business' => app(BusinessIdentity::class),
            'places' => $catalog->placeOptions(),
            'categories' => $catalog->categories(),
            'class' => $this->chosenClass(),
            'hold' => $this->hold(),
            'requirements' => $this->step === 'review' ? app(FaqCatalog::class)->all() : [],
            'stepNumber' => array_search($this->step, array_keys(self::STEPS), true) + 2,
            'stripeKey' => $this->step === 'payment' ? app(PaymentGateway::class)->publishableKey() : null,
        ]);
    }
}
