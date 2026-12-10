<?php

use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Filament\Pages\DocumentsLibrary;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/* Figma A15 "Documents library" (397:4994): latest version of every PDF, filter by type, search by booking or customer. */

beforeEach(function () {
    paymentsWorld($this);
    Storage::fake('documents');
    $this->a = managedBooking($this, name: 'Jordan A. Reyes');
    $this->b = managedBooking($this, pickup: '2027-07-01 10:00', return: '2027-07-04 10:00', name: 'Sam R. Ortiz');
    $docs = app(Documents::class);
    $docs->issue(DocumentKind::Invoice, $this->a);
    $docs->issue(DocumentKind::Invoice, $this->a);       // v2 replaces v1 in the list
    $docs->issue(DocumentKind::Confirmation, $this->b);
});

it('lists the newest version of each document with its booking, customer and links', function () {
    $this->actingAs(counterStaff());
    $inv = Document::where('kind', 'invoice')->where('version', 2)->first();
    $old = Document::where('kind', 'invoice')->where('version', 1)->first();

    Livewire::test(DocumentsLibrary::class)
        ->assertSee('Invoice & Payment Receipt')->assertSee('v2')->assertDontSee(route('admin.document', $old), false)
        ->assertSee('#'.$this->a->number)->assertSee('Jordan A. Reyes')->assertSee('Sam R. Ortiz')
        ->assertSee(route('admin.document', $inv), false)
        ->assertSee(ReservationWorkspace::getUrl(['number' => $this->a->number]), false);
});

it('filters by type and searches by booking number or customer', function () {
    $this->actingAs(counterStaff());

    Livewire::test(DocumentsLibrary::class)->set('type', 'confirmation')->assertSee('Sam R. Ortiz')->assertDontSee('Jordan A. Reyes');
    Livewire::test(DocumentsLibrary::class)->set('search', $this->a->number)->assertSee('Jordan A. Reyes')->assertDontSee('Sam R. Ortiz');
    Livewire::test(DocumentsLibrary::class)->set('search', 'ortiz')->assertSee('Sam R. Ortiz')->assertDontSee('Jordan A. Reyes');
});

it('is for staff who can see bookings', function () {
    $this->actingAs(User::factory()->create())->get(DocumentsLibrary::getUrl())->assertForbidden();
});
