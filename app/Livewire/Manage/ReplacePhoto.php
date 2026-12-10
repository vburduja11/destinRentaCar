<?php

namespace App\Livewire\Manage;

use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Emails\BookingNotifier;
use App\Domain\Fleet\WebpImageStore;
use App\Livewire\Concerns\ClearsPhotoErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Models\Driver;
use Illuminate\Contracts\View\View;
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

    public function save(LicenseImageStore $store): void
    {
        $isPhoto = function (string $attribute, mixed $file, \Closure $fail): void {
            $path = $file instanceof TemporaryUploadedFile ? (string) $file->getRealPath() : '';
            if (! WebpImageStore::isAcceptedImage($path)) {
                $fail(WebpImageStore::MESSAGE);
            }
        };
        $this->validate([
            'licensePhoto' => ['nullable', 'required_without:insurancePhoto', 'file', 'max:15360', $isPhoto],
            'insurancePhoto' => ['nullable', 'file', 'max:15360', $isPhoto],
        ], ['licensePhoto.required_without' => 'Add a new photo first.']);

        $driver = $this->driver();
        foreach (['license' => 'licensePhoto', 'insurance' => 'insurancePhoto'] as $kind => $property) {
            if ($this->{$property} instanceof TemporaryUploadedFile) {
                $store->store($driver, $kind, $this->{$property});
                $this->{$property} = null;
            }
        }
        $driver->update(['status' => DriverStatus::Pending, 'submitted_at' => now()]);
        app(BookingNotifier::class)->driverSubmitted($driver);
        activity()->performedOn($this->booking())->log('New license photo uploaded online for '.$driver->name);

        session()->flash('manage.notice', 'Thank you. Our team checks the new photo and emails you.');
        $this->redirectRoute('manage.dashboard', $this->number);
    }

    public function render(): View
    {
        return view('livewire.manage.photo', ['r' => $this->booking(), 'd' => $this->driver()]);
    }
}
