<?php

namespace App\Livewire\Manage;

use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Drivers\MinimumAge;
use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\BookingTrip;
use App\Domain\Manage\ChangeQuote;
use App\Domain\Payments\SavedCard;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Settings\Policy;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Livewire\Manage\Concerns\SavesChanges;
use App\Models\Addon;
use App\Models\Driver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Figma 336:690 "05 Add driver, extras & license photo". Paid in full when saved; staff check the new license by hand.
 *
 * @property-read Collection<int, array{addon: Addon, booked: int, room: int|null}> $extras
 * @property-read ChangeQuote|null $quote
 */
#[Layout('site.manage-layout')]
#[Title('Add a driver or extras')]
class AddDriverExtras extends Component
{
    use LoadsBooking, SavesChanges, WithFileUploads;
    use ShowsGatewayErrors;

    /** "extras": open without the driver form (from "Add extras"). */
    #[Url(except: '')]
    public string $only = '';

    public bool $withDriver = true;

    /** @var array<int, int> addon id => how many more */
    public array $more = [];

    /** @var array{name: string, dob: string, number: string, state: string, expires: string} */
    public array $driver = ['name' => '', 'dob' => '', 'number' => '', 'state' => '', 'expires' => ''];

    public ?TemporaryUploadedFile $licensePhoto = null;

    public ?TemporaryUploadedFile $insurancePhoto = null;

    public bool $consent = false;

    public function mount(string $number): void
    {
        $this->number = $number;
        if (! app(BookingChanges::class)->canChange($this->booking())) {
            $this->redirectRoute('manage.dashboard', $number);

            return;
        }
        $this->withDriver = $this->only !== 'extras' && $this->driverSlotFree();
    }

    public function add(int $id): void
    {
        $row = $this->extras->firstWhere('addon.id', $id);
        if ($row !== null && ($row['room'] === null || ($this->more[$id] ?? 0) < $row['room'])) {
            $this->more[$id] = ($this->more[$id] ?? 0) + 1;
        }
        $this->resetErrorBag('change');
        unset($this->quote);
    }

    public function remove(int $id): void
    {
        $this->more[$id] = max(0, ($this->more[$id] ?? 0) - 1);
        $this->more = array_filter($this->more);
        unset($this->quote);
    }

    public function toggleDriver(): void
    {
        $this->withDriver = ! $this->withDriver && $this->driverSlotFree();
        $this->resetErrorBag();
        unset($this->quote);
    }

    /** @return Collection<int, array{addon: Addon, booked: int, room: int|null}> */
    #[Computed]
    public function extras(): Collection
    {
        $r = $this->booking();
        $booked = BookingTrip::addons($r);
        $availability = app(AvailabilityService::class);

        return Addon::query()->where('is_active', true)->where('shown_online', true)->orderBy('sort')->get()
            ->map(function (Addon $a) use ($r, $booked, $availability) {
                $free = $availability->availableAddonUnits($a, $r->pickup_at, $r->return_at, ignoreReservationId: $r->id);
                $mine = $booked[$a->id] ?? 0;
                $caps = array_filter([$free === null ? null : $free - $mine, $a->max_per_reservation === null ? null : $a->max_per_reservation - $mine], fn ($v) => $v !== null);

                return ['addon' => $a, 'booked' => $mine, 'room' => $caps === [] ? null : max(0, min($caps))];
            })->values();
    }

    #[Computed]
    public function quote(): ?ChangeQuote
    {
        if (array_filter($this->more) === [] && ! $this->withDriver) {
            return null;
        }

        return app(BookingChanges::class)->quoteAdditions($this->booking(), $this->more, newDriver: $this->withDriver);
    }

    public function save(LicenseImageStore $store): void
    {
        $r = $this->booking();
        $driver = null;
        if ($this->withDriver) {
            $this->validateDriver(CarbonImmutable::instance($r->pickup_at), CarbonImmutable::instance($r->return_at));
        }
        $quote = $this->quote;
        if ($quote === null || ! $quote->ok()) {
            $this->addError('change', $quote->problems[0] ?? 'Add an extra or a driver first.');

            return;
        }
        if ($this->withDriver) {
            $driver = Driver::create([
                'customer_id' => $r->customer_id,
                'name' => trim($this->driver['name']),
                'dob' => CarbonImmutable::parse($this->driver['dob'])->toDateString(),
                'license_number' => trim($this->driver['number']),
                'license_state' => $this->driver['state'],
                'license_expires' => $this->driver['expires'],
                'status' => DriverStatus::Draft,
            ]);
            foreach (['license' => 'licensePhoto', 'insurance' => 'insurancePhoto'] as $kind => $property) {
                if ($this->{$property} instanceof TemporaryUploadedFile) {
                    $store->store($driver, $kind, $this->{$property});
                    $this->{$property} = null;
                }
            }
            $quote = app(BookingChanges::class)->quoteAdditions($r, $this->more, $driver);
        }
        $this->saveChange($quote);
    }

    private function driverSlotFree(): bool
    {
        $max = app(Policy::class)->get('drivers.max_additional_drivers');

        return ! is_int($max) || BookingTrip::additionalDrivers($this->booking()) < $max;
    }

    private function validateDriver(CarbonImmutable $pickup, CarbonImmutable $return): void
    {
        $isPhoto = function (string $attribute, mixed $file, \Closure $fail): void {
            $path = $file instanceof TemporaryUploadedFile ? (string) $file->getRealPath() : '';
            $info = is_file($path) ? @getimagesize($path) : false;
            if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                $fail('Use a photo (JPEG, PNG or WebP).');
            }
        };
        $insuranceRequired = app(Policy::class)->get('drivers.insurance_card_required') !== false;

        $this->withValidator(function (Validator $v) use ($pickup) {
            $v->after(function (Validator $v) use ($pickup) {
                if (! $v->errors()->has('driver.dob') && ($message = app(MinimumAge::class)->check(CarbonImmutable::parse($this->driver['dob']), $pickup)) !== null) {
                    $v->errors()->add('driver.dob', $message);
                }
            });
        })->validate([
            'driver.name' => ['required', 'string', 'max:120'],
            'driver.dob' => ['required', 'date', 'before:today'],
            'driver.number' => ['required', 'string', 'max:30'],
            'driver.state' => ['required', 'string', 'max:60'],
            'driver.expires' => ['required', 'date', 'after:'.$return->toDateString()],
            'licensePhoto' => ['required', 'file', 'max:15360', $isPhoto],
            'insurancePhoto' => [$insuranceRequired ? 'required' : 'nullable', 'file', 'max:15360', $isPhoto],
            'consent' => ['accepted'],
        ], [
            'licensePhoto.required' => 'Add a photo of the driver’s license.',
            'insurancePhoto.required' => 'Add a photo of the insurance card.',
            'driver.dob.before' => 'Enter the date of birth.',
            'driver.expires.after' => 'The license must be valid until after the return.',
            'consent.accepted' => 'Please agree so our team can check the license.',
        ], [
            'driver.name' => 'legal name', 'driver.dob' => 'date of birth', 'driver.number' => 'license number',
            'driver.state' => 'state or country', 'driver.expires' => 'expiry date',
        ]);
    }

    public function render(BookingChanges $changes, Policy $policy): View
    {
        $r = $this->booking();

        return view('livewire.manage.add', [
            'r' => $r,
            'instant' => $changes->instant(),
            'card' => SavedCard::for($r),
            'driverFee' => $policy->get('drivers.additional_driver_fee_cents'),
            'driverPer' => $policy->get('drivers.additional_driver_fee_per'),
            'addonPricing' => $policy->get('booking.addon_pricing'),
            'insuranceRequired' => $policy->get('drivers.insurance_card_required') !== false,
            'slotFree' => $this->driverSlotFree(),
        ]);
    }
}
