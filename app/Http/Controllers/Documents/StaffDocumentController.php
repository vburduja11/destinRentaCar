<?php

namespace App\Http\Controllers\Documents;

use App\Domain\Documents\Documents;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A05 Documents tab / A15 library: staff open any issued PDF version. Private, never cached. */
class StaffDocumentController
{
    public function __invoke(Request $request, Document $document, Documents $documents): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('reservations.view'), 403);

        return DocumentResponse::make($documents->contents($document), $document->fileName(), $request->boolean('download'));
    }
}
