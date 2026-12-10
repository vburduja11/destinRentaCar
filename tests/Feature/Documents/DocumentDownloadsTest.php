<?php

use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Domain\Manage\ManageAccess;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/* Spec §6 + A05 Documents tab: PDFs are private; staff download them, renters get their own from Manage My Booking. */

beforeEach(function () {
    paymentsWorld($this);
    Storage::fake('documents');
    $this->r = managedBooking($this, name: 'Jordan A. Reyes');
});

it('lets staff download an issued document as a PDF', function () {
    $doc = app(Documents::class)->issue(DocumentKind::Invoice, $this->r);
    $this->actingAs(counterStaff());

    $res = $this->get(route('admin.document', $doc))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($res->headers->get('Content-Disposition'))->toContain('invoice-INV-');
});

it('keeps documents from guests and staff without access', function () {
    $doc = app(Documents::class)->issue(DocumentKind::Invoice, $this->r);

    $this->get(route('admin.document', $doc))->assertRedirect();
    $this->actingAs(User::factory()->create())->get(route('admin.document', $doc))->assertForbidden();
});

it('gives the renter the newest copy of their own documents, issuing it the first time', function () {
    app(ManageAccess::class)->grant($this->r);

    $this->get(route('manage.document', [$this->r->number, 'confirmation']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('manage.document', [$this->r->number, 'confirmation']))->assertOk();
    expect(Document::where('kind', DocumentKind::Confirmation)->count())->toBe(1);
});

it('does not hand renters documents that do not apply yet', function () {
    app(ManageAccess::class)->grant($this->r);

    $this->get(route('manage.document', [$this->r->number, 'additional_charges']))->assertNotFound();
    $this->get(route('manage.document', [$this->r->number, 'nonsense']))->assertNotFound();
});

it('needs manage access for renter downloads', function () {
    $this->get(route('manage.document', [$this->r->number, 'confirmation']))->assertRedirect();
});

it('lists the renter\'s documents in Manage My Booking with download links', function () {
    app(ManageAccess::class)->grant($this->r);

    $this->get(route('manage.dashboard', ['number' => $this->r->number]))->assertOk()
        ->assertSee('Reservation Confirmation')->assertSee('Invoice & Payment Receipt')
        ->assertSee(route('manage.document', ['number' => $this->r->number, 'kind' => 'confirmation', 'download' => 1]), false)
        ->assertDontSee(route('manage.document', ['number' => $this->r->number, 'kind' => 'refund', 'download' => 1]), false);
});
