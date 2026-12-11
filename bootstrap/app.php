<?php

use App\Domain\Agency\NotFoundLog;
use App\Http\Middleware\ApplyRedirects;
use App\Http\Middleware\CountPageView;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Stripe signs its webhooks; it cannot send our CSRF token. Web Vitals beacons carry nothing to protect.
        $middleware->validateCsrfTokens(except: ['stripe/webhook', '_vitals']);
        // Staff-only routes outside the panel (license photos) send guests to the admin sign-in.
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
        // Notion I8: HSTS, content policy (our site + Stripe), no framing.
        $middleware->web(append: [SecurityHeaders::class]);
        // SEO phase 2: Agency redirects run before routing (so old paths with no route still move); page views
        // are counted after the response.
        $middleware->prepend(ApplyRedirects::class);
        $middleware->web(append: [CountPageView::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // SEO phase 2: every public 404 lands in Agency › Redirects › 404 log.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            rescue(fn () => app(NotFoundLog::class)->record($request), report: false);

            return null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
