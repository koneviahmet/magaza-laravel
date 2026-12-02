<?php

declare(strict_types=1);

use App\Http\Middleware\ApplyTheme;
use App\Http\Middleware\StorefrontMaintenance;
use App\Http\Middleware\ThrottleCustomerAuth;
use Laravel\Fortify\Features;

/*
 * Fortify yalnızca MAĞAZA MÜŞTERİLERİ içindir (customer guard). Yönetim paneli Filament'in
 * kendi girişini (web guard, users tablosu) kullanır ve bundan etkilenmez.
 */
return [
    'guard' => 'customer',
    'middleware' => ['web', ApplyTheme::class, StorefrontMaintenance::class, ThrottleCustomerAuth::class],
    'auth_middleware' => 'auth',
    'passwords' => 'customers',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'views' => true,
    'home' => '/hesabim',
    'prefix' => '',
    'domain' => null,
    'limiters' => [
        'login' => 'customer-login',
        'two-factor' => 'customer-two-factor',
    ],
    'paths' => [
        'login' => '/giris',
        'logout' => '/cikis',
        'password' => [
            'request' => '/sifremi-unuttum',
            'reset' => '/sifre-sifirla/{token}',
            'email' => '/sifremi-unuttum',
            'update' => '/sifre-sifirla',
            'confirm' => '/hesabim/sifre-onayla',
            'confirmation' => '/hesabim/sifre-onay-durumu',
        ],
        'register' => '/kayit',
        'verification' => [
            'notice' => '/hesabim/eposta-dogrulama',
            'verify' => '/hesabim/eposta-dogrulama/{id}/{hash}',
            'send' => '/hesabim/eposta-dogrulama/gonder',
        ],
        'user-profile-information' => [
            'update' => '/hesabim/bilgilerim',
        ],
        'user-password' => [
            'update' => '/hesabim/sifre',
        ],
        'two-factor' => [
            'login' => '/giris/iki-adimli-dogrulama',
            'enable' => '/hesabim/iki-adimli-dogrulama',
            'confirm' => '/hesabim/iki-adimli-dogrulama/onayla',
            'disable' => '/hesabim/iki-adimli-dogrulama',
            'qr-code' => '/hesabim/iki-adimli-dogrulama/qr',
            'secret-key' => '/hesabim/iki-adimli-dogrulama/anahtar',
            'recovery-codes' => '/hesabim/iki-adimli-dogrulama/kurtarma-kodlari',
        ],
    ],
    'redirects' => [
        'login' => '/hesabim',
        'logout' => '/',
        'password-confirmation' => null,
        'register' => '/hesabim',
        'email-verification' => '/hesabim',
        'password-reset' => '/giris',
    ],
    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::updateProfileInformation(),
        Features::updatePasswords(),
        // İsteğe bağlı müşteri 2FA (19.10): kodla onaylanmadan açılmaz, ayar değişikliği şifre onayı ister.
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
        // Passkey ileride; sosyal giriş anahtar gerektirir.
    ],
];
