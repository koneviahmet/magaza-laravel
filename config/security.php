<?php

declare(strict_types=1);

/*
 * Güvenlik başlıkları, CSP, bot koruması (Faz 14 — docs/plans/faz-14-guvenlik.md).
 */
return [
    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS', env('APP_ENV') === 'production'),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000), // ilk yayında 300 ile başlanabilir
        'include_subdomains' => true,
    ],

    // Ters vekil / CDN (örn. Cloudflare) arkasında gerçek istemci IP'si — hız sınırları ve yönetici IP kısıtı buna dayanır.
    // Virgülle IP/CIDR listesi veya "*" (yalnızca sunucuya başka yoldan erişilemiyorsa). Boş = vekil yok.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'referrer_policy' => 'strict-origin-when-cross-origin',
    'permissions_policy' => 'camera=(), microphone=(), geolocation=(), usb=(), payment=(self)',

    'csp' => [
        'enabled' => (bool) env('CSP_ENABLED', true),
        // true: yalnızca raporlar (engellemez). Canlıya ilk geçişte birkaç gün true önerilir.
        'report_only' => (bool) env('CSP_REPORT_ONLY', false),
        'report' => (bool) env('CSP_REPORT', false), // /csp-report uç noktasına rapor gönderilsin mi
    ],

    // Cloudflare Turnstile (https://developers.cloudflare.com/turnstile/) — anahtarlar yoksa kapalı.
    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', false),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],
];
