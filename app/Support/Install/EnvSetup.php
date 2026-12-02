<?php

declare(strict_types=1);

namespace App\Support\Install;

use Illuminate\Support\Facades\Mail;
use PDO;
use PDOException;
use Predis\Client;
use Throwable;

/**
 * Kurulumda altyapı bağlantılarını DENER ve .env'e yazar (Faz 20). Hata mesajları gizli değer içermez.
 * Web sihirbazı, kurulum API'si ve install.json aynı yöntemleri kullanır.
 */
final readonly class EnvSetup
{
    public function __construct(private string $envFile) {}

    public static function default(): self
    {
        return new self(InstallState::envFile());
    }

    /**
     * @param  array{host: string, port: int|string, database: string, username: string, password: string|null}  $db
     * @return array{ok: bool, error: string|null, created: bool, tables: int}
     */
    public function testDatabase(array $db, bool $create = false): array
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $db['database'])) {
            return ['ok' => false, 'error' => 'Veritabanı adı yalnızca harf, rakam ve alt çizgi içerebilir.', 'created' => false, 'tables' => 0];
        }

        $dsn = fn (?string $name): string => sprintf('mysql:host=%s;port=%d;%scharset=utf8mb4', $db['host'], (int) $db['port'], $name !== null ? "dbname={$name};" : '');
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5];

        try {
            $pdo = new PDO($dsn($db['database']), $db['username'], (string) $db['password'], $options);
            $created = false;
        } catch (PDOException $e) {
            if (! $create || ! str_contains($e->getMessage(), '1049')) { // 1049 = bilinmeyen veritabanı
                return ['ok' => false, 'error' => $this->pdoError($e), 'created' => false, 'tables' => 0];
            }
            try {
                $server = new PDO($dsn(null), $db['username'], (string) $db['password'], $options);
                $server->exec("CREATE DATABASE `{$db['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = new PDO($dsn($db['database']), $db['username'], (string) $db['password'], $options);
                $created = true;
            } catch (PDOException $e) {
                return ['ok' => false, 'error' => 'Veritabanı oluşturulamadı (yetki?): '.$this->pdoError($e), 'created' => false, 'tables' => 0];
            }
        }

        $statement = $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
        $tables = $statement === false ? 0 : (int) $statement->fetchColumn();

        return ['ok' => true, 'error' => null, 'created' => $created, 'tables' => $tables];
    }

    /** @param array{host: string, port: int|string, database: string, username: string, password: string|null} $db */
    public function writeDatabase(array $db): void
    {
        EnvWriter::write($this->envFile, [
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $db['host'],
            'DB_PORT' => (string) (int) $db['port'],
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'],
            'DB_PASSWORD' => (string) $db['password'],
        ], base_path('.env.example'));
    }

    /** @param array{host: string, port: int|string, password: string|null} $redis */
    public function testRedis(array $redis): ?string
    {
        try {
            $client = new Client(['host' => $redis['host'], 'port' => (int) $redis['port'], 'password' => $redis['password'] ?: null, 'timeout' => 2.0]);
            $client->ping();

            return null;
        } catch (Throwable $e) {
            return 'Redis bağlantısı kurulamadı: '.mb_substr($e->getMessage(), 0, 150);
        }
    }

    /**
     * Redis varsa oturum/önbellek/kuyruk Redis'te; yoksa dosya + veritabanı kuyruğu (doctor uyarır).
     *
     * @param  array{host: string, port: int|string, password: string|null}|null  $redis
     */
    public function writeCache(?array $redis): void
    {
        EnvWriter::write($this->envFile, $redis !== null ? [
            'REDIS_HOST' => $redis['host'],
            'REDIS_PORT' => (string) (int) $redis['port'],
            'REDIS_PASSWORD' => $redis['password'] ?: 'null',
            'SESSION_DRIVER' => 'redis',
            'CACHE_STORE' => 'redis',
            'QUEUE_CONNECTION' => 'redis',
        ] : [
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'database',
        ]);
    }

    /**
     * @param  array{host: string, port: int|string, username: string|null, password: string|null, encryption: string|null, from: string, from_name: string}  $mail
     */
    public function testMail(array $mail, string $to): ?string
    {
        try {
            Mail::build([
                'transport' => 'smtp',
                'host' => $mail['host'],
                'port' => (int) $mail['port'],
                'username' => $mail['username'] ?: null,
                'password' => $mail['password'] ?: null,
                'scheme' => $mail['encryption'] === 'ssl' ? 'smtps' : null,
                'timeout' => 10,
            ])->raw('Kurulum sihirbazından deneme e-postası. Bu e-postayı aldıysanız SMTP ayarlarınız çalışıyor.', function ($m) use ($mail, $to): void {
                $m->from($mail['from'], $mail['from_name'])->to($to)->subject('Deneme e-postası');
            });

            return null;
        } catch (Throwable $e) {
            return 'E-posta gönderilemedi: '.mb_substr($e->getMessage(), 0, 200);
        }
    }

    /** @param array{host: string, port: int|string, username: string|null, password: string|null, encryption: string|null, from: string, from_name: string} $mail */
    public function writeMail(array $mail): void
    {
        EnvWriter::write($this->envFile, [
            'MAIL_MAILER' => 'smtp',
            'MAIL_SCHEME' => $mail['encryption'] === 'ssl' ? 'smtps' : 'null',
            'MAIL_HOST' => $mail['host'],
            'MAIL_PORT' => (string) (int) $mail['port'],
            'MAIL_USERNAME' => $mail['username'] ?: 'null',
            'MAIL_PASSWORD' => $mail['password'] ?: 'null',
            'MAIL_FROM_ADDRESS' => $mail['from'],
            'MAIL_FROM_NAME' => $mail['from_name'],
        ]);
    }

    public function writeTurnstile(string $siteKey, string $secret): void
    {
        EnvWriter::write($this->envFile, ['TURNSTILE_ENABLED' => 'true', 'TURNSTILE_SITE_KEY' => $siteKey, 'TURNSTILE_SECRET_KEY' => $secret]);
    }

    private function pdoError(PDOException $e): string
    {
        // Sürücü mesajı kullanıcı/sunucu adı içerebilir ama parola içermez ("using password: YES").
        return mb_substr((string) preg_replace('/^SQLSTATE\[\w+\] \[\d+\] /', '', $e->getMessage()), 0, 200);
    }
}
