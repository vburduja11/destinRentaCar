{{--
  A driver's details on Manage My Booking (Send your license, Add a driver), with the same instant checks as booking
  step 4 (fix/input-validation). Options: d (array key), r (booking), states, warnings, insurance (bool), who, heading.
--}}
@php
    $checks = app(\App\Domain\Drivers\DriverChecks::class);
    $validFrom = $checks->validFrom($r->return_at)->toDateString();
    $today = \App\Support\LocalTime::fromUtc(now())->toDateString();
    $latestDob = \App\Support\LocalTime::fromUtc($r->pickup_at)->subYears($checks->minimumAge())->toDateString();
    [$numberMin, $numberMax] = $checks->licenseLength();
    $who = $who ?? 'Main driver';
@endphp
@if ($heading ?? true)<h2 class="text-h4 font-semibold text-ink">Driver’s license</h2>@endif
<div class="grid gap-4 sm:grid-cols-2">
    @include('livewire.booking.parts.field', ['model' => "$d.name", 'label' => 'Legal name', 'autocomplete' => 'name', 'check' => 'name', 'maxlength' => 120])
    @include('livewire.booking.parts.field', ['model' => "$d.dob", 'label' => 'Date of birth', 'type' => 'date', 'icon' => 'calendar', 'autocomplete' => 'bday', 'max' => $latestDob, 'check' => 'date-until', 'until' => $latestDob, 'message' => $who.' must be '.$checks->minimumAge().' or older'])
    @include('livewire.booking.parts.field', ['model' => "$d.licenseName", 'label' => 'Name on the license', 'autocomplete' => 'off', 'check' => 'name', 'maxlength' => 120, 'warning' => $warnings['license_name'] ?? null])
    @include('livewire.booking.parts.field', ['model' => "$d.number", 'label' => 'License number', 'icon' => 'license', 'autocomplete' => 'off', 'check' => 'license', 'min' => $numberMin, 'max' => $numberMax, 'maxlength' => 40])
    @include('livewire.booking.parts.field', ['model' => "$d.state", 'label' => 'State or country', 'type' => 'select', 'icon' => 'map-pin', 'options' => $states])
    @include('livewire.booking.parts.field', ['model' => "$d.expires", 'label' => 'License expiry date', 'type' => 'date', 'icon' => 'calendar', 'min' => $validFrom, 'check' => 'date-from', 'from' => $validFrom, 'message' => \App\Domain\Drivers\DriverChecks::LICENSE_ENDS])
    @if ($insurance)
        @include('livewire.booking.parts.field', ['model' => "$d.address", 'label' => 'Street address', 'icon' => 'map-pin', 'autocomplete' => 'address-line1', 'maxlength' => 120, 'wide' => true])
        @include('livewire.booking.parts.field', ['model' => "$d.city", 'label' => 'City', 'icon' => 'map-pin', 'autocomplete' => 'address-level2', 'maxlength' => 80])
        @include('livewire.booking.parts.field', ['model' => "$d.homeState", 'label' => 'State or country', 'type' => 'select', 'icon' => 'map-pin', 'options' => $states])
        @include('livewire.booking.parts.field', ['model' => "$d.zip", 'label' => 'ZIP code', 'icon' => 'map-pin', 'autocomplete' => 'postal-code', 'maxlength' => 12])
    @endif
</div>
@if ($insurance)
    <h2 class="text-h4 font-semibold text-ink">Your car insurance</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        @include('livewire.booking.parts.field', ['model' => "$d.insurer", 'label' => 'Insurance company', 'icon' => 'file', 'autocomplete' => 'off', 'maxlength' => 120])
        @include('livewire.booking.parts.field', ['model' => "$d.policy", 'label' => 'Policy number', 'icon' => 'file', 'autocomplete' => 'off', 'check' => 'policy', 'maxlength' => 60])
        @include('livewire.booking.parts.field', ['model' => "$d.insured", 'label' => 'Name on the policy', 'autocomplete' => 'off', 'check' => 'name', 'maxlength' => 120, 'warning' => $warnings['insured_name'] ?? null])
        @include('livewire.booking.parts.field', ['model' => "$d.insuranceExpires", 'label' => 'Insurance end date (on the card)', 'type' => 'date', 'icon' => 'calendar', 'min' => $validFrom, 'check' => 'date-from', 'from' => $validFrom, 'message' => \App\Domain\Drivers\DriverChecks::INSURANCE_ENDS])
    </div>
@endif
