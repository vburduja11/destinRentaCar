<?php

namespace App\Livewire\Manage;

use App\Domain\Drivers\MainDriverIntake;
use App\Livewire\Concerns\ClearsPhotoErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Phone and walk-in bookings: the renter sends the license and insurance card here; staff check them by hand. */
#[Layout('site.manage-layout')]
#[Title('Send your license')]
class AddLicense extends Component
{
    use ClearsPhotoErrors, LoadsBooking, WithFileUploads;

    /** @var array<string, string> */
    public array $driver = MainDriverIntake::EMPTY;

    public ?TemporaryUploadedFile $licensePhoto = null;

    public ?TemporaryUploadedFile $insurancePhoto = null;

    public bool $consent = false;

    public function mount(string $number): void
    {
        $this->number = $number;
        if (! app(MainDriverIntake::class)->needsLicense($this->booking())) {
            $this->redirectRoute('manage.dashboard', $number);

            return;
        }
        $this->driver['name'] = $this->driver['licenseName'] = $this->driver['insured'] = (string) $this->booking()->customer?->name;
    }

    public const PHOTOS = ['front' => 'licensePhoto', 'card' => 'insurancePhoto'];

    /** Instant check of one field when the renter leaves it (same rules as Send). */
    public function updated(string $name): void
    {
        if ($name === 'driver') {
            $this->driver += MainDriverIntake::EMPTY;
        }
        if (str_starts_with($name, 'driver.') && filled(data_get($this, $name))) {
            [$rules, $messages, $names] = app(MainDriverIntake::class)->rules($this->booking(), 'driver', self::PHOTOS);
            $this->resetErrorBag($name);
            $this->validateOnly($name, $rules, $messages, $names);
        }
    }

    public function save(MainDriverIntake $intake): void
    {
        $r = $this->booking();
        $this->driver = MainDriverIntake::clean($this->driver + MainDriverIntake::EMPTY);
        [$rules, $messages, $names] = $intake->rules($r, 'driver', self::PHOTOS);
        try {
            $this->withValidator($intake->after($r, 'driver', self::PHOTOS, $this->all()))->validate(
                $rules + ['consent' => ['accepted']],
                $messages + ['consent.accepted' => 'Please agree so our team can check the license.'],
                $names,
            );
        } catch (ValidationException $e) {
            $this->dispatch('drc-invalid');

            throw $e;
        }
        /** @var TemporaryUploadedFile $license */
        $license = $this->licensePhoto;
        /** @var TemporaryUploadedFile $card */
        $card = $this->insurancePhoto;
        $intake->submit($r, $this->driver, $license, $card, null);
        $this->licensePhoto = $this->insurancePhoto = null;

        session()->flash('manage.notice', 'Thank you. Our team checks your license by hand and emails you.');
        $this->redirectRoute('manage.dashboard', $this->number);
    }

    public function render(): View
    {
        $r = $this->booking();

        return view('livewire.manage.license', ['r' => $r, 'states' => MainDriverIntake::stateOptions(), 'warnings' => app(MainDriverIntake::class)->warnings($r, $this->driver)]);
    }
}
