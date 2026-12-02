<?php

declare(strict_types=1);

namespace App\Http\Controllers\Installer;

use App\Http\Controllers\Controller;
use App\Support\Install\EnvSetup;
use App\Support\Install\InstallConfig;
use App\Support\Install\InstallRunner;
use App\Support\Install\InstallState;
use App\Support\Install\Requirements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kurulum API'si (Faz 20.8) — yapay zekâ ajanı ya da betik için. Kapı: InstallerApiGate (Bearer belirteç, kurulmamış site).
 * Gövde: install.json biçimi (docs/install.schema.json); API'de parolalar gövdede `password` alanıyla verilebilir.
 * Yanıtlar gizli değer içermez (yönetici parolası verilmediyse tek kullanımlık şifre belirleme bağlantısı hariç).
 */
class InstallerApiController extends Controller
{
    public function status(): JsonResponse
    {
        $requirements = Requirements::check();

        return response()->json([
            'installed' => InstallState::isInstalled(),
            'core_version' => config('store.core_version'),
            'requirements_ok' => Requirements::passes($requirements),
            'requirements' => $requirements,
            'progress' => InstallState::progress(),
        ]);
    }

    /** Hiçbir şey yazmadan: girdi doğrulaması + veritabanı/Redis bağlantı denemesi. */
    public function check(Request $request): JsonResponse
    {
        ['config' => $config, 'errors' => $errors] = InstallConfig::parse((array) $request->json()->all(), fn (string $name): ?string => null);

        if ($config instanceof InstallConfig) {
            $errors = [...$errors, ...$config->prepareEnvironment(EnvSetup::default(), dryRun: true)];
        }

        return response()->json(['ok' => $errors === [] && Requirements::passes(Requirements::check()), 'errors' => $errors, 'requirements' => Requirements::check()], $errors === [] ? 200 : 422);
    }

    public function install(Request $request): JsonResponse
    {
        if (! Requirements::passes(Requirements::check())) {
            return response()->json(['ok' => false, 'errors' => ['Kritik sistem gereksinimleri karşılanmıyor; /kurulum/api/status yanıtındaki "fix" komutlarını uygulayın.']], 422);
        }

        ['config' => $config, 'errors' => $errors] = InstallConfig::parse((array) $request->json()->all(), fn (string $name): ?string => null);
        if (! $config instanceof InstallConfig) {
            return response()->json(['ok' => false, 'errors' => $errors], 422);
        }
        if (($errors = $config->prepareEnvironment(EnvSetup::default())) !== []) {
            return response()->json(['ok' => false, 'errors' => $errors], 422);
        }

        @set_time_limit(600);
        $results = resolve(InstallRunner::class)->runAll($config->context, InstallState::envFile(), $config->categories);
        $failed = collect($results)->firstWhere('status', 'failed');
        $admin = collect($results)->firstWhere('step', 'admin');
        $resetUrl = is_array($admin) && str_starts_with((string) $admin['message'], 'reset:') ? substr((string) $admin['message'], 6) : null;

        return response()->json([
            'ok' => $failed === null,
            'steps' => array_map(fn (array $r): array => [...$r, 'message' => str_starts_with((string) $r['message'], 'reset:') ? 'şifre belirleme bağlantısı üretildi' : $r['message']], $results),
            'admin_url' => rtrim($config->context->url, '/').'/'.$config->context->adminPath,
            'admin_password_reset_url' => $resetUrl,
            'next' => $failed === null
                ? ['php artisan store:doctor', 'Ödeme anahtarları ve yasal metinler: yönetim paneli (docs/LAUNCH.md)']
                : ['Hatayı giderip aynı isteği tekrarlayın; tamamlanan adımlar atlanır.'],
        ], $failed === null ? 200 : 500);
    }
}
