<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Payment\Drivers\Iyzico\IyzicoClient;
use App\Domain\Payment\Drivers\Iyzico\SdkIyzicoClient;
use App\Domain\Payment\PaymentManager;
use App\Domain\Promotion\Queries\PublicCampaigns;
use App\Listeners\Admin\RecordAdminLogin;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Policies\UserPolicy;
use App\Settings\PaymentSettings;
use App\Support\Auth\Roles;
use App\Support\Store\Store;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;
use Spatie\LaravelSettings\Events\SettingsSaved;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // İstek başına tek örnek (Octane uyumlu).
        $this->app->scoped(Store::class);
        $this->app->scoped(PublicCampaigns::class);
        $this->app->singleton(PaymentManager::class);
        // iyzico istemcisi: testlerde sahte istemciyle değiştirilir.
        $this->app->bind(function (): IyzicoClient {
            $s = resolve(PaymentSettings::class);

            return new SdkIyzicoClient((string) $s->iyzico_api_key, (string) $s->iyzico_secret_key, $s->iyzico_sandbox);
        });
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

        // Güvenilir vekiller (config önbelleğiyle de çalışır; env() önyüklemede kullanılmaz).
        $proxies = config('security.trusted_proxies');
        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }

        // Geliştirmede N+1, tanımsız özellik ve sessiz atama hatalarını yakala.
        Model::shouldBeStrict(! $production);

        // Canlıda migrate:fresh, db:wipe gibi yıkıcı komutları engelle.
        DB::prohibitDestructiveCommands($production);

        Password::defaults(fn () => $production
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        // Mağaza istek sınırları (SECURITY.md).
        RateLimiter::for('cart', fn (Request $request) => Limit::perMinute(60)->by($request->session()->getId() ?: $request->ip()));
        RateLimiter::for('checkout', fn (Request $request): array => [
            Limit::perMinute(10)->by('checkout:'.($request->session()->getId() ?: $request->ip())),
            Limit::perHour(30)->by('checkout-ip:'.$request->ip()),
        ]);

        // Kupon denemesi: kaba kuvvetle kod tahminine karşı (oturum + IP + müşteri).
        RateLimiter::for('coupon', fn (Request $request): array => array_filter([
            Limit::perMinute(10)->by('coupon:'.($request->session()->getId() ?: $request->ip())),
            Limit::perHour(30)->by('coupon-ip:'.$request->ip()),
            $request->user('customer') ? Limit::perHour(20)->by('coupon-c:'.$request->user('customer')->getAuthIdentifier()) : null,
        ]));

        // İletişim formu ve bülten: spam'e karşı.
        RateLimiter::for('contact', fn (Request $request): array => [
            Limit::perMinute(3)->by('contact:'.$request->ip()),
            Limit::perHour(10)->by('contact-h:'.$request->ip()),
        ]);

        // Sipariş takibi: numara tahminine karşı sıkı sınır.
        RateLimiter::for('order-lookup', fn (Request $request): array => [
            Limit::perMinute(5)->by('lookup:'.$request->ip()),
            Limit::perHour(30)->by('lookup-h:'.$request->ip()),
        ]);

        // Süper Admin tüm yetkilere sahiptir.
        Gate::before(fn (User $user): ?bool => $user->hasRole(Roles::SuperAdmin->value) ? true : null);

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);

        Event::listen(Login::class, [RecordAdminLogin::class, 'handleLogin']);
        Event::listen(Failed::class, [RecordAdminLogin::class, 'handleFailed']);

        // Ayar değişikliklerini denetim kaydına yaz.
        Event::listen(function (SettingsSaved $event): void {
            activity('settings')
                ->withProperties(['group' => $event->settings::group()])
                ->log('Ayarlar güncellendi');
        });
    }
}
