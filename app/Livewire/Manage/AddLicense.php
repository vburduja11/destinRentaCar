<?php

namespace App\Livewire\Manage;

use App\Domain\Drivers\MainDriverIntake;
use App\Livewire\Concerns\ClearsPhotoErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use Illuminate\Contracts\View\View;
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
        $this->driver['name'] = (string) $this->booking()->customer?->name;
    }

    public function save(MainDriverIntake $intake): void
    {
        $r = $this->booking();
        [$rules, $messages, $names] = $intake->rules($r, 'driver', 'licensePhoto', 'insurancePhoto');
        $this->withValidator($intake->ageCheck($r, 'driver', $this->driver))->validate(
            $rules + ['consent' => ['accepted']],
            $messages + ['consent.accepted' => 'Please agree so our team can check the license.'],
            $names,
        );
        /** @var TemporaryUploadedFile $license */
        $license = $this->licensePhoto;
        $intake->submit($r, $this->driver, $license, $this->insurancePhoto, null);
        $this->licensePhoto = $this->insurancePhoto = null;

        session()->flash('manage.notice', 'Thank you. Our team checks your license by hand and emails you.');
        $this->redirectRoute('manage.dashboard', $this->number);
    }

    public function render(): View
    {
        return view('livewire.manage.license', ['r' => $this->booking(), 'states' => MainDriverIntake::stateOptions()]);
    }
}
