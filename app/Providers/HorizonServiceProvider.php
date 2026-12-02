<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Auth\Permissions;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // Yerel ortamda Horizon herkese açıktır (Horizon varsayılanı).
        // Diğer ortamlarda yalnızca 'view system' yetkisi olanlar (Süper Admin, Yönetici) görür.
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user?->can(Permissions::ViewSystem->value) ?? false);
    }
}
