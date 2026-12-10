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
