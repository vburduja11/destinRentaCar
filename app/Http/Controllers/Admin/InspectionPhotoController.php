<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Inspections\Inspections;
use App\Models\InspectionPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Inspection photos for staff: private disk, signed short-lived link, never cached. */
class InspectionPhotoController
{
    public function __invoke(Request $request, InspectionPhoto $photo): Response
    {
        abort_unless($request->user()?->can('inspections.view') ?? false, 403);

        return response(Storage::disk(Inspections::DISK)->get($photo->path) ?? '', 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
