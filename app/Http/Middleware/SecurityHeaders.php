<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notion I8: HSTS over HTTPS, a content policy that allows only our site and Stripe, no framing by others.
 * Livewire and Alpine need inline scripts and eval, so those stay allowed for our own origin.
 * A response that sets its own policy (the email preview) keeps it.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        if (! $h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', $this->policy());
        }
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Camera for license photos and inspection photos on the iPad; nothing else.
        $h->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(self "https://js.stripe.com")');
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(): string
    {
        $stripe = 'https://js.stripe.com https://*.js.stripe.com';
        $dev = '';
        if (app()->isLocal() && Vite::isRunningHot()) {
            // `make dev`: the Vite server serves scripts and hot reload.
            $hot = trim((string) file_get_contents(Vite::hotFile()));
            $ws = preg_replace('#^http#', 'ws', $hot);
            $dev = ' '.$hot.' '.$ws;
        }

        return implode('; ', [
            "default-src 'self'",
            // Google Analytics loads only after cookie consent (resources/js/site/analytics.js); the map on /contact
            // loads only when the visitor presses "Show the map".
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' ".$stripe.' https://www.googletagmanager.com'.$dev,
            "style-src 'self' 'unsafe-inline'".$dev,
            "img-src 'self' data: blob: https://*.stripe.com https://*.google-analytics.com https://*.googletagmanager.com",
            "font-src 'self' data:".$dev,
            "connect-src 'self' https://api.stripe.com https://*.stripe.com https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com".$dev,
            "frame-src 'self' https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com https://www.google.com https://maps.google.com",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            // heic2any converts iPhone photos in a Web Worker started from a blob: URL (QA BUG-03).
            "worker-src 'self' blob:",
        ]);
    }
}
