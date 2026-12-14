<?php

namespace App\Providers\Filament;

use App\Http\Controllers\Dashboard\PrintMonthlyReportController;
use App\Http\Middleware\UseIndonesian;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The internal team dashboard (Digital workflow now, other departments later):
 * dashboard.ozmedianet.com when DASHBOARD_DOMAIN is set, else /dashboard.
 * Only @ozmedianet.com accounts with a dashboard role (see User::isDashboardUser()).
 * Invite-only: no registration; users set their password from the emailed link.
 */
class DashboardPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $domain = config('oz.domains.dashboard');

        return $panel
            ->id('dashboard')
            ->domain($domain)
            ->path($domain ? '' : 'dashboard')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->favicon(asset('favicon.svg'))
            ->login()
            ->passwordReset()
            ->authPasswordBroker('dashboard')
            ->brandName('OZ Dashboard')
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Dashboard/Resources'), for: 'App\Filament\Dashboard\Resources')
            ->discoverPages(in: app_path('Filament/Dashboard/Pages'), for: 'App\Filament\Dashboard\Pages')
            ->discoverWidgets(in: app_path('Filament/Dashboard/Widgets'), for: 'App\Filament\Dashboard\Widgets')
            ->pages([
                Dashboard::class,
            ])
            // Inner closure on its own line so route:cache serializes the right one (see AdminPanelProvider).
            ->authenticatedRoutes(function () {
                Route::get('monthly-reports/{report}/print', PrintMonthlyReportController::class)->name('monthly-reports.print');
            })
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persistent, so Livewire requests are in Indonesian too.
            ->middleware([UseIndonesian::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
