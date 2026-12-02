<?php

declare(strict_types=1);

namespace App\Support\Install;

use App\Domain\Administration\Actions\CreateAdminUserAction;
use App\Domain\Administration\Data\AdminUserData;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\InstallSettings;
use App\Settings\ThemeSettings;
use App\Support\Auth\Roles;
use Database\Seeders\CatalogAttributesSeeder;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\LegalDocumentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Kurulum adımları. Her adım tekrar çalıştırılabilir (idempotent): var olan rol, kullanıcı, ayar ve klasör yeniden oluşturulmaz.
 * Migration'lar geri alınmaz (veri kaybı riski); başarısız kurulum --force ile tekrar çalıştırılır.
 */
final class Installer
{
    public function migrate(): void
    {
        Artisan::call('migrate', ['--force' => true]);
    }

    public function seedBase(): void
    {
        foreach ([RolesAndPermissionsSeeder::class, CatalogAttributesSeeder::class, CheckoutSeeder::class, LegalDocumentSeeder::class] as $seeder) {
            Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]);
        }
    }

    public function seedDemo(): void
    {
        Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class, '--force' => true]);
    }

    public function applySettings(InstallContext $ctx): void
    {
        $general = resolve(GeneralSettings::class);
        $general->store_name = $ctx->name;
        $general->save();

        $theme = resolve(ThemeSettings::class);
        $theme->active = $ctx->theme;
        $theme->save();
    }

    /**
     * Süper Admin. Şifre verilmediyse kullanılamaz rastgele şifre atanır ve tek kullanımlık "şifre belirle" bağlantısı döner.
     *
     * @return array{user: User, created: bool, reset_url: string|null}
     */
    public function admin(InstallContext $ctx, ?string $appKey = null): array
    {
        $existing = User::query()->where('email', mb_strtolower($ctx->adminEmail))->first();
        if ($existing instanceof User) {
            return ['user' => $existing, 'created' => false, 'reset_url' => null];
        }

        $user = resolve(CreateAdminUserAction::class)->handle(new AdminUserData(
            name: $ctx->adminName,
            email: mb_strtolower($ctx->adminEmail),
            role: Roles::SuperAdmin,
            password: $ctx->adminPassword ?? Str::password(40),
        ));

        $resetUrl = null;
        if ($ctx->adminPassword === null) {
            $panel = Filament::getPanel('admin');
            $token = Password::broker($panel->getAuthPasswordBroker())->createToken($user);
            $resetUrl = self::resetUrl($ctx, $user->getEmailForPasswordReset(), $token, $appKey ?? (string) config('app.key'));
        }

        return ['user' => $user, 'created' => true, 'reset_url' => $resetUrl];
    }

    /**
     * Filament'in imzalı "şifre belirle" bağlantısı — YENİ panel yolu ve adresiyle. Kurulum sürecinde çalışan uygulama eski
     * yolu ve (ilk kurulumda) henüz yüklenmemiş anahtarı bilir; Laravel'in imzası (HMAC-SHA256, sıralı sorgu, mutlak adres)
     * burada aynı biçimde, .env'e yazılan anahtarla üretilir.
     */
    public static function resetUrl(InstallContext $ctx, string $email, string $token, string $appKey): string
    {
        $unsigned = rtrim($ctx->url, '/').'/'.trim($ctx->adminPath, '/').'/password-reset/reset?'.Arr::query(['email' => $email, 'token' => $token]);

        return $unsigned.'&signature='.hash_hmac('sha256', $unsigned, $appKey);
    }

    /** sites/{code}/ iskeleti (siteye özel görünüm, çeviri ve kod ezmeleri). */
    public function siteSkeleton(string $code): string
    {
        $root = base_path("sites/{$code}");
        File::ensureDirectoryExists("{$root}/views");
        File::ensureDirectoryExists("{$root}/lang");

        if (! is_file("{$root}/README.md")) {
            File::put("{$root}/README.md", "# {$code}\n\nBu siteye özel ezmeler (docs/THEMES.md, docs/DEPLOY.md):\n\n- `views/` — tema görünümlerini ezer (`theme::` ad alanında önce burası aranır)\n- `lang/tr.json` — arayüz metni ezmeleri\n- `bootstrap.php` — çekirdeği değiştirmeden siteye özel kod (olay dinleyici, makro)\n");
        }
        if (! is_file("{$root}/lang/tr.json")) {
            File::put("{$root}/lang/tr.json", "{}\n");
        }
        if (! is_file("{$root}/bootstrap.php")) {
            File::put("{$root}/bootstrap.php", "<?php\n\ndeclare(strict_types=1);\n\n// Siteye özel kod. Kullanılabilir değişkenler: \$store (App\\Support\\Store\\Store), \$app.\n// Örnek: Event::listen(OrderPlaced::class, fn (\$e) => ...);\n");
        }

        return $root;
    }

    public function storageLink(): void
    {
        if (! file_exists(public_path('storage'))) {
            Artisan::call('storage:link');
        }
    }

    public function markInstalled(): void
    {
        $install = resolve(InstallSettings::class);
        $install->installed_at ??= now()->toIso8601String();
        $install->core_version = (string) config('store.core_version');
        $install->updated_at = now()->toIso8601String();
        $install->save();

        activity('install')->withProperties(['version' => $install->core_version])->log('Mağaza kuruldu / güncellendi');
    }

    public static function isInstalled(): bool
    {
        try {
            return resolve(InstallSettings::class)->installed_at !== null;
        } catch (\Throwable) {
            return false;
        }
    }
}
