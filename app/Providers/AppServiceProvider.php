<?php

namespace App\Providers;

use App\Domain\Input\DnsMailDomains;
use App\Domain\Input\FakeMailDomains;
use App\Domain\Input\MailDomains;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\StripePaymentGateway;
use App\Models\User;
use BladeUI\Icons\Factory as IconFactory;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stripe when a secret key is set; the in-memory fake in tests and keyless local work.
        // Production never falls back to the fake. Live keys only at launch (Phase 14).
        $this->app->singleton(PaymentGateway::class, function ($app) {
            $secret = (string) config('services.stripe.secret');
            if ($secret === '' || $app->runningUnitTests()) {
                if ($app->environment('production')) {
                    throw new RuntimeException('STRIPE_SECRET is not set.');
                }

                return new FakePaymentGateway;
            }

            return new StripePaymentGateway(
                new StripeClient(['api_key' => $secret, 'stripe_version' => config('services.stripe.api_version')]),
                config('services.stripe.key'),
                (string) config('services.stripe.webhook_secret'),
                config('services.stripe.payment_method_configuration') ?: null,
                (bool) config('services.stripe.extended_authorization'),
            );
        });

        // fix/input-validation: the email "dns" check; a fake in tests so no test needs the network.
        $this->app->singleton(MailDomains::class, fn ($app) => $app->runningUnitTests()
            ? new FakeMailDomains
            : new DnsMailDomains);

        // Admin icons exported from Figma (Admin sidebar 375:891): drc-dashboard, drc-settings, ...
        $this->callAfterResolving(IconFactory::class, function (IconFactory $icons): void {
            $icons->add('drc', ['path' => resource_path('svg/admin'), 'prefix' => 'drc']);
            // Website icons exported from Figma (Website — Homepage, Booking flow): site-phone, site-calendar, ...
            $icons->add('site', ['path' => resource_path('svg/site'), 'prefix' => 'site']);
        });
    }

    public function boot(): void
    {
        // Staff list "Last login" (Notion I3); quiet so it doesn't fill the activity log.
        Event::listen(Login::class, function (Login $e): void {
            if ($e->user instanceof User) {
                $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
        // Website building blocks from Figma: <x-site::logo>, <x-site::button>, <x-site::car-card>, ...
        Blade::anonymousComponentPath(resource_path('views/site/partials'), 'site');
        // PDF building blocks (spec §6): <x-pdf::layout>, <x-pdf::parts.hero>
        Blade::anonymousComponentPath(resource_path('views/pdf'), 'pdf');
    }
}
