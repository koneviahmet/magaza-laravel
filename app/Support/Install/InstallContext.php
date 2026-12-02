<?php

declare(strict_types=1);

namespace App\Support\Install;

use App\Domain\Shared\Enums\Currency;
use Illuminate\Validation\Rules\Password;

/** store:install sırasında toplanan değerler. Şifreler yalnızca bellekte; log'a/çıktıya yazılmaz. */
final readonly class InstallContext
{
    /** @param list<string> $locales */
    public function __construct(
        public string $code,
        public string $name,
        public string $url,
        public string $theme,
        public string $currency,
        public array $locales,
        public string $orderPrefix,
        public string $adminPath,
        public string $adminName,
        public string $adminEmail,
        public ?string $adminPassword,
        public bool $demo,
    ) {}

    /**
     * Ortak doğrulama kuralları (CLI, web sihirbazı, install.json).
     *
     * @param  list<string>  $themes
     * @return array<string, list<mixed>>
     */
    public static function rules(array $themes): array
    {
        return [
            'code' => ['required', 'regex:/^[a-z0-9][a-z0-9-]{1,19}$/'],
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'url', app()->isProduction() ? 'starts_with:https://' : 'starts_with:http'],
            'theme' => ['required', 'in:'.implode(',', $themes)],
            'currency' => ['required', 'in:'.implode(',', array_map(fn (Currency $c): string => $c->value, Currency::cases()))],
            'prefix' => ['required', 'regex:/^[A-Z0-9]{2,6}$/'],
            'adminPath' => ['required', 'regex:/^[a-z0-9][a-z0-9-]{2,40}$/', 'not_in:admin,yonetim-panel,giris,hesabim,kurulum'],
            'adminName' => ['required', 'string', 'max:100'],
            'adminEmail' => ['required', 'email'],
            'adminPassword' => ['nullable', Password::min(12)->letters()->mixedCase()->numbers()],
        ];
    }

    public static function validCode(string $code): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{1,19}$/', $code);
    }

    /** @return array<string, string|bool> .env'e yazılacak siteye özel değerler (gizli değer içermez). */
    public function env(): array
    {
        return [
            'APP_NAME' => $this->name,
            'APP_URL' => rtrim($this->url, '/'),
            'STORE_CODE' => $this->code,
            'STORE_THEME' => $this->theme,
            'STORE_CURRENCY' => $this->currency,
            'STORE_LOCALES' => implode(',', $this->locales),
            'STORE_ORDER_PREFIX' => $this->orderPrefix,
            'ADMIN_PATH' => $this->adminPath,
        ];
    }
}
