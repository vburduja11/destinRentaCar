<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fleet & customers › Newsletter › Download CSV: confirmed, still-subscribed addresses only. Owner and Manager. */
class NewsletterCsvController
{
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('reports.view'), 403);
        activity()->causedBy($user)->log('Exported newsletter subscribers CSV');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'confirmed_at', 'signed_up_on'], escape: '');
            NewsletterSubscriber::whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->orderBy('email')
                ->each(fn (NewsletterSubscriber $s) => fputcsv($out, [$s->email, $s->confirmed_at?->toIso8601String(), $s->source], escape: ''));
            fclose($out);
        }, 'newsletter-subscribers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
