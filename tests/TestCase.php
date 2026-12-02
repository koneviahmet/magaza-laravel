<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * Depo içi eklentilerin tabloları test şemasıyla birlikte (işlem başlamadan) kurulur: etkinleştirme testlerinde
     * migration zaten çalışmış olur ve MySQL'in DDL'de örtük commit'i RefreshDatabase işlemini bozmaz (Faz 22).
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        foreach (glob(base_path('plugins/*/database/migrations')) ?: [] as $path) {
            $this->app['migrator']->path($path);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Testlerde gerçek dış servise (ödeme, SMS, Turnstile…) istek gidemez; her çağrı Http::fake ile taklit edilmeli.
        Http::preventStrayRequests();

        // Kurulum durumu (belirteç, kilit, ilerleme) test başına ayrı geçici klasörde; projenin storage/'ına yazılmaz.
        config(['store.install_state_dir' => sys_get_temp_dir().'/tesbih-install-'.getmypid().'-'.bin2hex(random_bytes(4))]);
    }
}
