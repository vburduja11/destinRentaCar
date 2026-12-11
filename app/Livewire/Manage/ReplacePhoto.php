<?php

namespace App\Livewire\Manage;

use App\Domain\Drivers\DocumentPhoto;
use App\Domain\Drivers\DriverChecks;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Emails\BookingNotifier;
use App\Livewire\Concerns\ClearsPhotoErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Models\Driver;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** "Upload license photo" from the dashboard: staff asked for a clearer photo; it goes back to the check queue. */
#[Layout('site.manage-layout')]
#[Title('Upload a new photo')]
class ReplacePhoto extends Component
{
    use ClearsPhotoErrors, LoadsBooking, WithFileUploads;

    #[Locked]
    public string $driverId = '';

    public ?TemporaryUploadedFile $licensePhoto = null;

    public ?TemporaryUploadedFile $insurancePhoto = null;

    public function mount(string $number, string $driver): void
    {
        $this->number = $number;
        $this->driverId = $driver;
        $this->driver();
    }

    public function driver(): Driver
    {
        return $this->booking()->drivers()->where('public_id', $this->driverId)->firstOrFail();
    }

    /** New end dates when the nightly check marked a document expired (fix/input-validation). */
    public string $expires = '';

    public string $insuranceExpires = '';

    /** @return list<string> which documents ended too soon: license and/or insurance */
    public function expired(): array
    {
        $driver = $this->driver();
        if ($driver->status !== DriverStatus::Expired) {
            return [];
        }

        return array_values(array_intersect(['license', 'insurance'], array_map(fn ($f) => str_replace('_expired', '', $f), $driver->review_flags ?? [])));
    }

    public function save(LicenseImageStore $store): void
    {
        $driver = $this->driver();
        $expired = $this->expired();
        $r = $this->booking();
        $checks = app(DriverChecks::class);
        $kb = app(DocumentPhoto::class)->maxMb() * 1024;
        $photo = function (string $attribute, mixed $file, \Closure $fail): void {
            $problem = $file instanceof TemporaryUploadedFile ? app(DocumentPhoto::class)->problem((string) $file->getRealPath()) : null;
            if ($problem !== null) {
                $fail($problem);
            }
        };
        $validFrom = $checks->validFrom($r->return_at)->toDateString();
        $rules = [
            'licensePhoto' => [in_array('license', $expired, true) ? 'required' : 'nullable', ...($expired === [] ? ['required_without:insurancePhoto'] : []), 'file', 'max:'.$kb, $photo],
            'insurancePhoto' => [in_array('insurance', $expired, true) ? 'required' : 'nullable', 'file', 'max:'.$kb, $photo],
        ];
        if (in_array('license', $expired, true)) {
            $rules['expires'] = ['required', 'date', 'after_or_equal:'.$validFrom];
        }
        if (in_array('insurance', $expired, true)) {
            $rules['insuranceExpires'] = ['required', 'date', 'after_or_equal:'.$validFrom];
        }
        try {
            $this->validate($rules, [
                'licensePhoto.required_without' => 'Add a new photo first.',
                'licensePhoto.required' => 'Add a photo of the new license.',
                'insurancePhoto.required' => 'Add a photo of the new insurance card.',
                'expires.after_or_equal' => DriverChecks::LICENSE_ENDS,
                'insuranceExpires.after_or_equal' => DriverChecks::INSURANCE_ENDS,
            ], ['expires' => 'license expiry date', 'insuranceExpires' => 'policy end date']);
        } catch (ValidationException $e) {
            $this->dispatch('drc-invalid');

            throw $e;
        }

        foreach (['license' => 'licensePhoto', 'insurance' => 'insurancePhoto'] as $kind => $property) {
            if ($this->{$property} instanceof TemporaryUploadedFile) {
                $store->store($driver, $kind, $this->{$property});
                $this->{$property} = null;
            }
        }
        $flags = array_values(array_diff($driver->review_flags ?? [], ['license_expired', 'insurance_expired']));
        $driver->update(array_filter([
            'license_expires' => in_array('license', $expired, true) ? $this->expires : null,
            'insurance_expires' => in_array('insurance', $expired, true) ? $this->insuranceExpires : null,
        ]) + ['status' => DriverStatus::Pending, 'submitted_at' => now(), 'review_flags' => $flags ?: null]);
        app(BookingNotifier::class)->driverSubmitted($driver);
        activity()->performedOn($r)->log(($expired ? 'New '.implode(' and ', $expired).' sent online for ' : 'New license photo uploaded online for ').$driver->name);

        session()->flash('manage.notice', 'Thank you. Our team checks the new photo and emails you.');
        $this->redirectRoute('manage.dashboard', $this->number);
    }

    public function render(): View
    {
        $r = $this->booking();

        return view('livewire.manage.photo', [
            'r' => $r, 'd' => $this->driver(), 'expired' => $this->expired(),
            'validFrom' => app(DriverChecks::class)->validFrom($r->return_at)->toDateString(),
        ]);
    }
}
