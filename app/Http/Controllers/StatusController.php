<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Settings\CommerceSettings;
use App\Support\Store\Store;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Geçici ana sayfa: altyapı durumu. Faz 5'te tema ana sayfası ile değişecek.
 * Teknik ayrıntılar yalnızca canlı olmayan ortamlarda gösterilir.
 */
class StatusController extends Controller
{
    public function __invoke(Store $store, CommerceSettings $commerce): View
    {
        $showDetails = ! app()->isProduction();

        return view('status', [
            'store' => $store,
            'commerce' => $commerce,
            'showDetails' => $showDetails,
            'samplePrices' => [
                'Kehribar tesbih' => $store->money(129990),
                'Oltu taşı tesbih' => $store->money(84950),
                'Kuka tesbih' => $store->money(45000),
            ],
            'checks' => $showDetails ? $this->checks() : [],
            'phases' => $showDetails ? $this->phases() : [],
        ]);
    }

    /** @return array<string, array{ok: bool, detail: string}> */
    private function checks(): array
    {
        return [
            'Veritabanı (MySQL)' => $this->check(fn (): string => DB::connection()->getDatabaseName()),
            'Önbellek (Redis)' => $this->check(function (): string {
                Cache::put('status:ping', 'pong', 10);

                return Cache::get('status:ping') === 'pong' ? 'yaz/oku çalışıyor' : throw new \RuntimeException('okunamadı');
            }),
            'Kuyruk' => $this->check(fn (): string => (string) config('queue.default')),
            'Oturum' => $this->check(fn (): string => config('session.driver').(config('session.encrypt') ? ' · şifreli' : '')),
            'Ayarlar' => $this->check(fn (): string => DB::table('settings')->count().' kayıt'),
            'Roller' => $this->check(fn (): string => Role::query()->count().' rol tanımlı'),
        ];
    }

    /** @return array{ok: bool, detail: string} */
    private function check(callable $probe): array
    {
        try {
            return ['ok' => true, 'detail' => (string) $probe()];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => class_basename($e)];
        }
    }

    /**
     * docs/PLAN.md özet tablosundan faz listesi.
     *
     * @return list<array{no: string, title: string, status: string}>
     */
    private function phases(): array
    {
        $file = base_path('docs/PLAN.md');

        if (! is_file($file)) {
            return [];
        }

        preg_match_all('/^\|\s*(\d+)\s*\|\s*([^|]+?)\s*\|\s*([^|]+?)\s*\|$/m', (string) file_get_contents($file), $rows, PREG_SET_ORDER);

        return array_map(fn (array $r): array => ['no' => $r[1], 'title' => $r[2], 'status' => $r[3]], $rows);
    }
}
