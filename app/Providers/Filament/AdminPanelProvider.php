<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Support\NavigationGroup;
use App\Http\Middleware\RestrictAdminIp;
use App\Http\Middleware\SetPanelLocale;
use App\Settings\AdminSettings;
use App\Settings\GeneralSettings;
use App\Support\Auth\Permissions;
use App\Support\Plugins\PluginPanelBridge;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Throwable;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            // config() — store() değil: boot sırasında DB'ye dokunulmaz (migrate öncesi güvenli).
            ->path(trim((string) config('store.admin_path'), '/'))
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: fn (): bool => app()->isProduction() || (bool) config('store.admin_require_2fa'))
            ->brandName(fn (): string => store()->name())
            ->brandLogo(fn (): ?string => $this->logoUrl())
            ->favicon(fn (): ?string => $this->faviconUrl())
            ->colors(fn (): array => ['primary' => $this->primaryColor()])
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups(NavigationGroup::class)
            ->navigationItems([
                NavigationItem::make('horizon')
                    ->label(fn (): string => __('admin.nav.horizon'))
                    ->url(fn (): string => url((string) config('horizon.path')), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedQueueList)
                    ->group(NavigationGroup::System)
                    ->sort(90)
                    ->visible(fn (): bool => (bool) auth()->user()?->can(Permissions::ViewSystem->value)),
                NavigationItem::make('storefront')
                    ->label(fn (): string => __('admin.nav.storefront'))
                    ->url(fn (): string => url('/'), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedBuildingStorefront)
                    ->sort(-1),
            ])
            ->databaseNotifications()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->pages([Dashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([AccountWidget::class])
            ->plugin(new PluginPanelBridge) // etkin eklentilerin panel kayıtları (Faz 22.3)
            ->middleware([
                RestrictAdminIp::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                SetPanelLocale::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /** @return array<int|string, string> */
    private function primaryColor(): array
    {
        try {
            return Color::hex(resolve(AdminSettings::class)->primary_color);
        } catch (Throwable) {
            return Color::Amber; // Ayar tablosu henüz yoksa (ilk kurulum).
        }
    }

    private function logoUrl(): ?string
    {
        $path = rescue(fn () => resolve(GeneralSettings::class)->logo_path, report: false);

        return $path ? Storage::disk('public')->url($path) : null;
    }

    private function faviconUrl(): ?string
    {
        $path = rescue(fn () => resolve(GeneralSettings::class)->favicon_path, report: false);

        return $path ? Storage::disk('public')->url($path) : null;
    }
}
