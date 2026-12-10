<?php

namespace App\Http\Controllers\Documents;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A05 "Emails" tab: the stored HTML of a sent email, shown as it went out. No scripts, no remote loads. */
class EmailPreviewController
{
    public function __invoke(Request $request, EmailLog $log): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('reservations.view'), 403);

        return response($log->html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
