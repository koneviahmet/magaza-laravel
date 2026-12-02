<?php

declare(strict_types=1);

namespace App\Support\Install;

use App\Domain\Catalog\Actions\ImportCategoryTreeAction;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Kurulum adımları — CLI (`store:install`), web sihirbazı (/kurulum) ve kurulum API'si AYNI adımları çalıştırır (Faz 20.3).
 * Her adım tekrar çalıştırılabilir; tamamlananlar `InstallState::progress()`'e yazılır, yarıda kalan kurulum kaldığı yerden sürer.
 */
final readonly class InstallRunner
{
    public function __construct(private Installer $installer) {}

    /**
     * @return array<string, array{label: string, run: Closure(): ?string}> sıralı adımlar; run() isteğe bağlı bir not döndürür
     */
    public function steps(InstallContext $ctx, string $envFile, bool $categories = false): array
    {
        $steps = [
            'env' => ['label' => '.env güncelleniyor', 'run' => function () use ($envFile, $ctx): ?string {
                EnvWriter::write($envFile, $ctx->env(), base_path('.env.example'));
                if (blank(EnvWriter::read($envFile, 'APP_KEY'))) {
                    EnvWriter::write($envFile, ['APP_KEY' => 'base64:'.base64_encode(random_bytes(32))]);
                }

                return null;
            }],
            'migrate' => ['label' => 'Veritabanı tabloları', 'run' => fn (): ?string => $this->call($this->installer->migrate(...))],
            'seed' => ['label' => 'Roller, iller, kargo, yasal metin iskeletleri', 'run' => fn (): ?string => $this->call($this->installer->seedBase(...))],
            'settings' => ['label' => 'Mağaza ayarları', 'run' => fn (): ?string => $this->call(fn () => $this->installer->applySettings($ctx))],
            'site' => ['label' => 'Site klasörü (sites/'.$ctx->code.')', 'run' => fn (): ?string => $this->call(fn (): string => $this->installer->siteSkeleton($ctx->code))],
            'storage' => ['label' => 'Medya bağlantısı (storage:link)', 'run' => fn (): ?string => $this->call($this->installer->storageLink(...))],
        ];

        $tree = base_path("sites/{$ctx->code}/catalog/categories.php");
        if ($categories && is_file($tree)) {
            $steps['categories'] = ['label' => 'Kategori ağacı (sites/'.$ctx->code.')', 'run' => function () use ($tree): string {
                $data = require $tree;
                $stats = resolve(ImportCategoryTreeAction::class)->handle(is_array($data) ? array_values($data) : []);

                return "{$stats['created']} kategori eklendi";
            }];
        }
        if ($ctx->demo) {
            $steps['demo'] = ['label' => 'Demo katalog', 'run' => fn (): ?string => $this->call($this->installer->seedDemo(...))];
        }

        $steps['admin'] = ['label' => 'Süper Admin', 'run' => function () use ($ctx, $envFile): string {
            $admin = $this->installer->admin($ctx, EnvWriter::read($envFile, 'APP_KEY') ?: null);

            return $admin['created'] ? ($admin['reset_url'] !== null ? 'reset:'.$admin['reset_url'] : 'oluşturuldu') : 'zaten vardı';
        }];
        $steps['finish'] = ['label' => 'Sürüm kaydı ve önbellekler', 'run' => function (): ?string {
            $this->installer->markInstalled();
            InstallState::lock(); // web kurulumcusu ve API kalıcı olarak kapanır
            if (app()->isProduction()) {
                Artisan::call('optimize');
            }

            return null;
        }];

        return $steps;
    }

    /**
     * Tek adımı çalıştırır ve ilerlemeye yazar. Hata mesajı kısaltılır; gizli değer içermez (adımlar şifre almaz).
     *
     * @param  array{label: string, run: Closure(): ?string}  $step
     * @return array{step: string, label: string, status: string, message: string|null}
     */
    public function run(string $key, array $step): array
    {
        try {
            $note = ($step['run'])();
            $public = $note !== null && str_starts_with($note, 'reset:') ? 'şifre belirleme bağlantısı üretildi' : $note;
            InstallState::record($key, 'done', $public);

            return ['step' => $key, 'label' => $step['label'], 'status' => 'done', 'message' => $note];
        } catch (Throwable $e) {
            report($e);
            InstallState::record($key, 'failed', class_basename($e).': '.$e->getMessage());

            return ['step' => $key, 'label' => $step['label'], 'status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 300)];
        }
    }

    /**
     * Tüm adımlar (tamamlananlar atlanır). İlk hatada durur.
     *
     * @return list<array{step: string, label: string, status: string, message: string|null}>
     */
    public function runAll(InstallContext $ctx, string $envFile, bool $categories = false, bool $resume = true): array
    {
        $done = $resume ? array_keys(array_filter(InstallState::progress(), fn (array $p): bool => $p['status'] === 'done')) : [];
        $results = [];

        foreach ($this->steps($ctx, $envFile, $categories) as $key => $step) {
            if (in_array($key, $done, true) && $key !== 'finish') {
                $results[] = ['step' => $key, 'label' => $step['label'], 'status' => 'skipped', 'message' => 'daha önce tamamlandı'];

                continue;
            }

            $result = $this->run($key, $step);
            $results[] = $result;
            if ($result['status'] === 'failed') {
                break;
            }
        }

        return $results;
    }

    private function call(callable $fn): null
    {
        $fn();

        return null;
    }
}
