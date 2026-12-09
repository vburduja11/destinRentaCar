<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Drivers\LicenseImageStore;
use App\Models\LicenseImage;
use App\Models\LicenseImageView;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Spec §11: license photos only through a short-lived signed link, for staff, never cached, every view logged. */
class LicenseImageController
{
    public function __invoke(Request $request, LicenseImage $image, LicenseImageStore $store): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('drivers.view'), 403);

        LicenseImageView::create([
            'license_image_id' => $image->id,
            'driver_id' => $image->driver_id,
            'user_id' => $user->id,
            'ip' => $request->ip(),
            'viewed_at' => now(),
        ]);

        return response($store->read($image), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.$image->displayName().'"',
        ]);
    }
}
