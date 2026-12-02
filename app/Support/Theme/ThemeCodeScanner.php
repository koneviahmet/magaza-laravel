<?php

declare(strict_types=1);

namespace App\Support\Theme;

use App\Domain\Content\Actions\MenuBuilder;
use App\Domain\Legal\Actions\LegalDocumentActions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;

/**
 * Tema kodu denetimi (K-085): temalar yalnızca sunum içerir. `theme.php` ve Blade görünümlerinde
 * veritabanı yazma, Action çağrısı, dış istek, dosya/kabuk erişimi ve ortam değişkeni okuma yasak.
 * Kullanım: mimari testi (depodaki temalar), `theme:validate`, zip tema yüklemesi.
 * Not: statik denetimdir — Blade/PHP'nin tümünü kanıtlayamaz; bu yüzden zip yükleme varsayılan kapalıdır (K-086).
 */
final class ThemeCodeScanner
{
    /** @var list<string> */
    private const array FUNCTIONS = [
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'eval', 'assert', 'create_function',
        'file_put_contents', 'fopen', 'fwrite', 'unlink', 'rename', 'copy', 'mkdir', 'rmdir', 'touch', 'chmod', 'symlink', 'tempnam',
        'curl_init', 'curl_exec', 'fsockopen', 'stream_socket_client', 'file_get_contents', 'readfile',
        'env', 'putenv', 'getenv', 'ini_set', 'set_include_path', 'dl', 'header', 'setcookie', 'mail',
        'call_user_func', 'call_user_func_array', 'unserialize', 'extract', 'parse_str', 'serialize',
        'base64_decode', 'gzinflate', 'str_rot13', 'hex2bin', 'phpinfo', 'resolve_app_writer',
    ];

    /** @var list<string> facade/sınıf kısa adları (statik çağrı) */
    private const array CLASSES = ['DB', 'Schema', 'Http', 'Storage', 'File', 'Artisan', 'Process', 'Mail', 'Notification', 'Queue', 'Bus', 'Crypt', 'Hash', 'Auth', 'Gate', 'Session', 'Cookie', 'Config'];

    /** @var list<string> nesne yöntemleri (Eloquent yazma vb.) */
    private const array METHODS = ['save', 'saveQuietly', 'delete', 'update', 'forceDelete', 'create', 'insert', 'upsert', 'truncate', 'forceFill', 'increment', 'decrement', 'attach', 'detach', 'sync', 'touch', 'restore', 'statement', 'unprepared', 'currentOrCreate', 'publish'];

    /** @var list<string> */
    private const array SUPERGLOBALS = ['$_GET', '$_POST', '$_REQUEST', '$_COOKIE', '$_SERVER', '$_FILES', '$_ENV', '$_SESSION', '$GLOBALS'];

    /** @var list<string> Yasak ad alanları (iş mantığı, personel modeli, kurulum, ham veritabanı) */
    private const array NAMESPACES = ['App\\Models\\', 'App\\Support\\Install\\', DB::class, 'Illuminate\\Database\\'];

    /** @var list<string> Action ad alanında olup salt okunan sunum yardımcıları */
    private const array ALLOWED = [MenuBuilder::class, LegalDocumentActions::class];

    /** @return list<array{file: string, line: int, rule: string}> */
    public function scanDirectory(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }

        $violations = [];
        foreach ((new Finder)->files()->in($dir)->name(['*.php'])->ignoreDotFiles(false) as $file) {
            $path = $file->getPathname();
            $relative = ltrim(str_replace($dir, '', $path), '/');
            foreach ($this->scanCode($this->phpSource($path), $relative) as $v) {
                $violations[] = $v;
            }
        }

        return $violations;
    }

    /** @return list<array{file: string, line: int, rule: string}> */
    public function scanCode(string $php, string $file = 'kod'): array
    {
        $tokens = token_get_all($php);
        $violations = [];
        $add = function (int $line, string $rule) use (&$violations, $file): void {
            $violations[] = ['file' => $file, 'line' => $line, 'rule' => $rule];
        };

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            if (! is_array($t)) {
                if ($t === '`') {
                    $add(0, 'kabuk komutu (backtick)');
                }

                continue;
            }
            [$id, $text, $line] = $t;

            if ($id === T_EVAL) {
                $add($line, 'eval');
            }
            if (in_array($id, [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE], true)) {
                $add($line, 'dosya dâhil etme (include/require)');
            }
            if ($id === T_VARIABLE && in_array($text, self::SUPERGLOBALS, true)) {
                $add($line, "süper global {$text}");
            }
            if (in_array($id, [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING], true)) {
                $name = ltrim($text, '\\');
                $next = $this->nextMeaningful($tokens, $i);
                $prev = $this->prevMeaningful($tokens, $i);

                if ($this->forbiddenNamespace($name)) {
                    $add($line, "yasak sınıf {$name}");
                }
                if ($next === '(' && ! in_array($prev, ['->', '?->', '::', 'function', 'new'], true) && in_array(strtolower($name), self::FUNCTIONS, true)) {
                    $add($line, "yasak fonksiyon {$name}()");
                }
                if ($next === '::' && in_array(class_basename($name), self::CLASSES, true)) {
                    $add($line, "yasak statik çağrı {$name}::");
                }
                if ($next === '(' && in_array($prev, ['->', '?->', '::'], true) && in_array($name, self::METHODS, true)) {
                    $add($line, "yazma yöntemi {$name}()");
                }
            }
        }

        return $violations;
    }

    /** Blade dosyası derlenmiş PHP'ye çevrilir (yönergeler, {{ }} ifadeleri ve @php blokları dâhil). */
    private function phpSource(string $path): string
    {
        $source = (string) file_get_contents($path);

        return str_ends_with($path, '.blade.php') ? Blade::compileString($source) : $source;
    }

    private function forbiddenNamespace(string $name): bool
    {
        // İş mantığı (Action) yasak; sorgu, enum, değer nesnesi, model okuma serbest (yazma yöntemleri ayrıca yakalanır).
        if (preg_match('/^App\\\\Domain\\\\[A-Za-z]+\\\\Actions\\\\/', $name)) {
            return ! in_array($name, self::ALLOWED, true);
        }
        foreach (self::NAMESPACES as $ns) {
            if (str_starts_with($name, $ns)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, mixed> $tokens */
    private function nextMeaningful(array $tokens, int $i): ?string
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return is_array($t) ? $t[1] : $t;
        }

        return null;
    }

    /** @param array<int, mixed> $tokens */
    private function prevMeaningful(array $tokens, int $i): ?string
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return is_array($t) ? $t[1] : $t;
        }

        return null;
    }
}
