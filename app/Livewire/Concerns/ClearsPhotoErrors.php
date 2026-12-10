<?php

namespace App\Livewire\Concerns;

/**
 * A refused photo upload leaves its message under the tile (QA BUG-03); the next photo that arrives clears it.
 */
trait ClearsPhotoErrors
{
    public function updatedLicensePhoto(): void
    {
        $this->resetErrorBag('licensePhoto');
    }

    public function updatedInsurancePhoto(): void
    {
        $this->resetErrorBag('insurancePhoto');
    }
}
