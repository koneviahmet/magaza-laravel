<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewCustomer;
use App\Actions\Fortify\ResetCustomerPassword;
use App\Actions\Fortify\UpdateCustomerPassword;
use App\Actions\Fortify\UpdateCustomerProfile;
use App\Domain\Cart\CartResolver;
use App\Domain\Customer\Actions\AttachCartToCustomerAction;
use App\Domain\Customer\Actions\ClaimGuestOrdersAction;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Notifications\AccountSecurityChanged;
use App\View\Data\Seo;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Fortify;

/** Müşteri kimlik doğrulaması (Fortify, `customer` guard). Ekranlar aktif temadan gelir. */
class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewCustomer::class);
        Fortify::resetUserPasswordsUsing(ResetCustomerPassword::class);
        Fortify::updateUserPasswordsUsing(UpdateCustomerPassword::class);
        Fortify::updateUserProfileInformationUsing(UpdateCustomerProfile::class);

        // Askıya alınmış / silinmiş hesap: genel "bilgiler hatalı" mesajı (durum sızdırılmaz).
        Fortify::authenticateUsing(function (Request $request): ?Customer {
            $customer = Customer::query()->where('email', mb_strtolower(trim((string) $request->input('email'))))->first();

            if ($customer === null || $customer->password === null || ! Hash::check((string) $request->input('password'), $customer->password)) {
                return null;
            }

            return $customer->status->canLogIn() ? $customer : null;
        });

        $page = $this->authPage(...);
        Fortify::loginView(fn (): View => $page('theme::account.auth.login', __s('Giriş yap')));
        Fortify::registerView(fn (): View => $page('theme::account.auth.register', __s('Üye ol')));
        Fortify::requestPasswordResetLinkView(fn (): View => $page('theme::account.auth.forgot-password', __s('Şifremi unuttum')));
        Fortify::resetPasswordView(fn (Request $request): View => $page('theme::account.auth.reset-password', __s('Yeni şifre'), ['request' => $request]));
        Fortify::verifyEmailView(fn (): View => $page('theme::account.auth.verify-email', __s('E-posta doğrulama')));
        Fortify::confirmPasswordView(fn (): View => $page('theme::account.auth.confirm-password', __s('Şifrenizi onaylayın')));
        Fortify::twoFactorChallengeView(fn (): View => $page('theme::account.auth.two-factor-challenge', __s('İki adımlı doğrulama')));

        RateLimiter::for('customer-login', fn (Request $request): array => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perHour(20)->by('login-email:'.mb_strtolower((string) $request->input('email'))),
        ]);

        // Doğrulama kodu denemesi: yarım kalmış giriş oturumu başına (IP değişse de) sınırlı.
        RateLimiter::for('customer-two-factor', fn (Request $request): array => [
            Limit::perMinute(5)->by('2fa:'.$request->session()->get('login.id').'|'.$request->ip()),
            Limit::perHour(20)->by('2fa-user:'.$request->session()->get('login.id')),
        ]);

        Event::listen(function (Login $event): void {
            if (! $event->user instanceof Customer) {
                return;
            }
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            resolve(AttachCartToCustomerAction::class)->handle($event->user, resolve(CartResolver::class)->current());
        });

        // Çıkışta sepet çerezi bırakılır: sepet hesaba bağlı kalır, ortak bilgisayarda görünmez.
        Event::listen(function (Logout $event): void {
            if ($event->user instanceof Customer) {
                resolve(CartResolver::class)->forget();
            }
        });

        // 2FA açıldı (kodla onaylandı) / kapatıldı → hesap sahibine e-posta.
        Event::listen(function (TwoFactorAuthenticationConfirmed $event): void {
            $this->customer($event->user)?->notify(new AccountSecurityChanged(true));
        });
        Event::listen(function (TwoFactorAuthenticationDisabled $event): void {
            // Onaylanmamış kurulumun iptali de bu olayı tetikler; yalnızca açık olan kapatılınca bildir.
            $customer = $this->customer($event->user);
            if ($customer instanceof Customer && ($customer->getPrevious()['two_factor_confirmed_at'] ?? null) !== null) {
                $customer->notify(new AccountSecurityChanged(false));
            }
        });

        Event::listen(function (Verified $event): void {
            if ($event->user instanceof Customer) {
                resolve(ClaimGuestOrdersAction::class)->handle($event->user);
            }
        });
    }

    /** Fortify olaylarının belgesi `App\Models\User` der; bu kurulumda guard müşteri modelidir. */
    private function customer(object $user): ?Customer
    {
        return $user instanceof Customer ? $user : null;
    }

    /**
     * Müşteri kimlik ekranları aktif temadan, arama motorlarına kapalı.
     *
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    private function authPage(string $view, string $title, array $data = []): View
    {
        return view($view, ['seo' => tap(Seo::make($title), fn (Seo $s): true => $s->noindex = true), ...$data]);
    }
}
