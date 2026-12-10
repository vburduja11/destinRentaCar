<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Http\Middleware\CounterIdleTimeout;
use App\Http\Middleware\SecurityHeaders;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            // Notion I8: authenticator app + recovery codes. Required only once live (DRC_MFA_REQUIRED, on in
            // production); before that staff may turn it on from their profile, so test logins stay simple.
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->brandName('Destin Rent A Car')],
                isRequired: fn (): bool => (bool) config('drc.mfa_required'),
            )
            ->brandName('Destin Rent A Car')
            // Shell from Figma: Admin sidebar (375:891) + Admin top bar (375:1286).
            ->brandLogo(fn () => view('filament.admin.brand'))
            ->brandLogoHeight('auto')
            ->topbar(false)
            ->userMenu(false)
            ->darkMode(false)
            ->sidebarWidth('16.5rem')
            ->maxContentWidth(Width::Full)
            ->navigationGroups([
                NavigationGroup::make('Operations')->collapsible(false),
                NavigationGroup::make('Fleet & customers')->collapsible(false),
                NavigationGroup::make('Money')->collapsible(false),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => Blade::render("@vite('resources/js/admin.js')"))
            ->renderHook(PanelsRenderHook::CONTENT_BEFORE, fn () => view('filament.admin.topbar'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.admin.signed-in'))
            ->colors([
                // Gulf-deep from the Figma brand.
                'primary' => '#007a66',
                'policy' => '#6d28d9',
            ])
            // Geist is declared in the theme (resources/css/tokens.css), so no font URL.
            ->font('Geist', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            // Sub-pages (e.g. Settings) as tabs on top: no extra column on the iPad.
            ->subNavigationPosition(SubNavigationPosition::Top)
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
                SecurityHeaders::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                CounterIdleTimeout::class,
            ]);
    }
}
