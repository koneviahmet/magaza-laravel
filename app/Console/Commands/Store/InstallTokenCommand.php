<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Support\Install\EnvWriter;
use App\Support\Install\InstallState;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Web kurulum sihirbazını (/kurulum) ve kurulum API'sini açan tek kullanımlık belirteç (K-087).
 * `.env` yoksa örnekten oluşturur ve uygulama anahtarı üretir (sihirbazın oturum/çerez şifrelemesi için).
 */
#[Description('Web kurulum sihirbazı için tek kullanımlık belirteç üretir (bir kez gösterilir).')]
#[Signature('store:install-token {--reopen : Kurulu sitede kilidi kaldırıp yeniden kurulum aç (canlıda kapalı)}')]
class InstallTokenCommand extends Command
{
    public function handle(): int
    {
        if ($this->option('reopen')) {
            if (app()->isProduction()) {
                $this->components->error('--reopen canlı ortamda kullanılamaz.');

                return self::FAILURE;
            }
            InstallState::reopen();
        }

        if (InstallState::isInstalled()) {
            $this->components->error('Site zaten kurulu; kurulum sihirbazı kapalı. Güncelleme: php artisan store:update');

            return self::FAILURE;
        }

        $env = base_path('.env');
        if (! is_file($env)) {
            copy(base_path('.env.example'), $env);
            @chmod($env, 0600);
            $this->components->info('.env, .env.example dosyasından oluşturuldu.');
        }
        if (blank(EnvWriter::read($env, 'APP_KEY'))) {
            EnvWriter::write($env, ['APP_KEY' => 'base64:'.base64_encode(random_bytes(32))]);
            $this->components->info('Uygulama anahtarı üretildi.');
        }

        $token = InstallState::issueToken();

        $this->components->warn('Belirteç yalnızca şimdi gösterilir; kurulum bitince geçersiz olur.');
        $this->line('  Belirteç : '.$token);
        $this->line('  Sihirbaz : '.rtrim((string) config('app.url'), '/').'/kurulum');
        $this->line('  API      : Authorization: Bearer <belirteç> → /kurulum/api/status');

        return self::SUCCESS;
    }
}
