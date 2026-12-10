<?php

use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;

/* Spec §6: PDFs on US Letter, stored privately, every version kept, numbered like Figma. */

beforeEach(function () {
    paymentsWorld($this);
    Storage::fake('documents');
    $this->r = managedBooking($this, name: 'Jordan A. Reyes');
    $this->docs = app(Documents::class);
});

it('issues a confirmation and an invoice as real PDFs on the private disk', function () {
    $digits = substr($this->r->number, 4);
    $confirmation = $this->docs->issue(DocumentKind::Confirmation, $this->r);
    $invoice = $this->docs->issue(DocumentKind::Invoice, $this->r);

    expect($confirmation->number)->toBe($this->r->number)
        ->and($invoice->number)->toBe('INV-'.$digits.'-1')
        ->and($invoice->version)->toBe(1);
    $bytes = Storage::disk('documents')->get($invoice->path);
    expect($bytes)->toStartWith('%PDF')
        ->and(hash('sha256', $bytes))->toBe($invoice->sha256)
        ->and($invoice->size)->toBe(strlen($bytes));
});

it('keeps each version when a document is issued again', function () {
    $first = $this->docs->issue(DocumentKind::Invoice, $this->r);
    $second = $this->docs->issue(DocumentKind::Invoice, $this->r);

    expect($second->number)->toBe($first->number)->and($second->version)->toBe(2)
        ->and($this->docs->latest($this->r, DocumentKind::Invoice)->id)->toBe($second->id)
        ->and(Storage::disk('documents')->exists($first->path))->toBeTrue()
        ->and(Document::count())->toBe(2);
});

it('prints the booking, the renter, every line and what was paid, never a full card number', function () {
    $html = $this->docs->html(DocumentKind::Invoice, $this->r);

    expect($html)->toContain('Invoice &amp; Payment Receipt')->toContain('#'.$this->r->number)
        ->toContain('Jordan A. Reyes')->toContain('Ford Mustang or Similar')
        ->toContain('Visa •• 4242')->toContain('Balance due')->toContain('$0.00')
        ->not->toContain('4242 4242');
});
