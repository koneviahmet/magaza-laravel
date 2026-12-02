<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Mağaza (site) yapılandırması
|--------------------------------------------------------------------------
|
| Siteye özel temel değerler. Bunlar .env'den gelir ve kurulum anındaki
| varsayılanlardır; çalışma zamanında değişebilen ayarlar (logo, iletişim,
| KDV gösterimi vb.) Faz 2'de veritabanı ayarlarına taşınacaktır.
|
*/
return [

    // Çekirdek sürümü (semver). Her sürümde artırılır; store:update kurulu sürümü kaydeder (docs/DEPLOY.md).
    'core_version' => '1.0.0-beta.1',

    // Sitenin kısa kodu: override klasörü (sites/{code}), önbellek/Redis/oturum/Horizon önekleri.
    'code' => env('STORE_CODE', 'default'),

    // Varsayılan tema (themes/{slug}). Admin panelden değiştirilebilecek.
    'theme' => env('STORE_THEME', 'sade'),

    // ISO 4217 para birimi kodu. Tutarlar kuruş (integer) olarak saklanır.
    'currency' => env('STORE_CURRENCY', 'TRY'),

    // Sipariş numarası öneki, örn. TSB-2026-000123
    'order_prefix' => env('STORE_ORDER_PREFIX', 'ORD'),

    // Sitenin desteklediği diller (ilk dil varsayılandır). Örn: STORE_LOCALES=tr,en
    'locales' => array_values(array_filter(explode(',', (string) env('STORE_LOCALES', 'tr')))),

    // Yönetim paneli yolu.
    'admin_path' => env('ADMIN_PATH', 'yonetim'),

    // Panelde 2FA zorunlu mu? Canlı ortamda bu değerden bağımsız olarak HER ZAMAN zorunludur.
    // Yalnızca yerel geliştirmede ADMIN_REQUIRE_2FA=false ile kapatılabilir.
    'admin_require_2fa' => (bool) env('ADMIN_REQUIRE_2FA', true),

    // Yönetim paneline erişebilecek IP/CIDR listesi (virgülle). Boşsa kısıtlama yok.
    // Panelden değil buradan yönetilir: yanlış girişle herkesin kilitlenmesini önlemek için (K-015).
    'admin_allowed_ips' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))))),

    // Web/API kurulum belirteci (Faz 20, K-087). Boş = yalnızca `php artisan store:install-token` ile üretilen.
    // Otomasyonda en az 24 karakter rastgele değer; kurulumdan sonra .env'den silin (kurulu sitede zaten kullanılamaz).
    'install_token' => env('INSTALL_TOKEN'),
    // Kurulumun yazdığı .env ve durum klasörü (boş = proje .env / storage/app/install). Hazırlık/deneme ortamları için.
    'install_env_file' => env('INSTALL_ENV_FILE'),
    'install_state_dir' => env('INSTALL_STATE_DIR'),
    // Kurulu temalar (zip/alt tema) — paylaşılan depoda, dağıtımda kaybolmaz (Faz 21.9).
    'themes_path' => env('THEMES_PATH', storage_path('app/themes')),
    // Panelden zip ile tema yükleme (K-086): Blade = PHP, yükleme kod çalıştırmak demektir. Varsayılan KAPALI; yalnızca Süper Admin.
    'themes_allow_upload' => (bool) env('THEMES_ALLOW_UPLOAD', false),

    // Eklentiler (Faz 22, K-092): depo içi + kurulanlar (paylaşılan depoda). Eklenti kodu tam yetkili PHP'dir.
    'plugins_path' => env('PLUGINS_PATH', base_path('plugins')),
    'plugins_installed_path' => env('PLUGINS_INSTALLED_PATH', storage_path('app/plugins')),
    // Panelden zip ile eklenti yükleme = sunucuya kod dağıtmak. Varsayılan KAPALI; yalnızca Süper Admin.
    'plugins_allow_upload' => (bool) env('PLUGINS_ALLOW_UPLOAD', false),
    // Güvenli mod: hiçbir eklenti yüklenmez (eklenti siteyi açılmaz hâle getirdiyse).
    'plugins_safe_mode' => (bool) env('PLUGINS_SAFE_MODE', false),
    // Eklenti migration bağlantısı (boş = varsayılan). Testlerde DDL ayrı oturumda çalışsın diye.
    'plugins_migration_connection' => env('PLUGINS_MIGRATION_CONNECTION'),
];
