<?php

namespace App\Http\Controllers\Documents;

use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Models\Reservation;
use Illuminate\Http\Response;

/** Manage My Booking: the renter's own PDFs (newest copy, issued the first time it is asked for). */
class RenterDocumentController
{
    public function __invoke(string $number, string $kind, Documents $documents): Response
    {
        $reservation = Reservation::query()->where('number', $number)->firstOrFail();
        $available = $documents->forRenter($reservation);
        $type = DocumentKind::tryFrom($kind);
        abort_if($type === null || ! array_key_exists($kind, $available), 404);

        $document = $documents->latestOrIssue($type, $reservation, $available[$kind]);

        return DocumentResponse::make($documents->contents($document), $document->fileName(), false);
    }
}
