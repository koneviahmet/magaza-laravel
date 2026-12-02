<?php

declare(strict_types=1);

namespace App\Support\Hooks;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Stringable;
use Throwable;

/**
 * WordPress tarzı eylem/süzgeç kancaları (Faz 21.1).
 *
 * - Eylem çıktısı: View/Htmlable olduğu gibi, düz metin KAÇIŞLANIR (XSS), null boş.
 * - Kayıtlar kaynağa göre (core, theme, plugin:…) tutulur; tema değişince/önizlemede tema kayıtları temizlenir.
 * - Öncelik küçük olan önce; eşitte kayıt sırası.
 */
final class Hooks
{
    /** @var array<string, list<array{callback: callable, priority: int, source: string, seq: int}>> */
    private array $actions = [];

    /** @var array<string, list<array{callback: callable, priority: int, source: string, seq: int}>> */
    private array $filters = [];

    private int $seq = 0;

    public function addAction(string $name, callable $callback, int $priority = 10, string $source = 'core'): void
    {
        $this->warnUnknown($name, false, $source);
        $this->actions[$name][] = ['callback' => $callback, 'priority' => $priority, 'source' => $source, 'seq' => $this->seq++];
    }

    public function addFilter(string $name, callable $callback, int $priority = 10, string $source = 'core'): void
    {
        $this->warnUnknown($name, true, $source);
        $this->filters[$name][] = ['callback' => $callback, 'priority' => $priority, 'source' => $source, 'seq' => $this->seq++];
    }

    public function doAction(string $name, mixed ...$args): HtmlString
    {
        $html = '';
        foreach ($this->sorted($this->actions[$name] ?? []) as $listener) {
            try {
                $html .= self::render(($listener['callback'])(...$args));
            } catch (Throwable $e) {
                $this->failed($name, $listener['source'], $e);
            }
        }

        return new HtmlString($html);
    }

    public function applyFilters(string $name, mixed $value, mixed ...$args): mixed
    {
        foreach ($this->sorted($this->filters[$name] ?? []) as $listener) {
            try {
                $value = ($listener['callback'])($value, ...$args);
            } catch (Throwable $e) {
                $this->failed($name, $listener['source'], $e); // değer değişmeden sonraki dinleyiciye
            }
        }

        return $value;
    }

    public function hasAction(string $name): bool
    {
        return ($this->actions[$name] ?? []) !== [];
    }

    /** Bir kaynağın (ör. "theme") tüm kayıtlarını siler. */
    public function forgetSource(string $source): void
    {
        foreach (['actions', 'filters'] as $type) {
            foreach ($this->{$type} as $name => $listeners) {
                $this->{$type}[$name] = array_values(array_filter($listeners, fn (array $l): bool => $l['source'] !== $source));
            }
        }
    }

    /** @return array{actions: array<string, list<string>>, filters: array<string, list<string>>} kanca → kaynaklar (theme:hooks komutu) */
    public function inventory(): array
    {
        return ['actions' => $this->summary($this->actions), 'filters' => $this->summary($this->filters)];
    }

    /**
     * @param  array<string, list<array{callback: callable, priority: int, source: string, seq: int}>>  $all
     * @return array<string, list<string>>
     */
    private function summary(array $all): array
    {
        $out = [];
        foreach ($all as $name => $listeners) {
            if ($listeners !== []) {
                $out[$name] = array_map(fn (array $l): string => $l['source'].' ('.$l['priority'].')', $this->sorted($listeners));
            }
        }

        return $out;
    }

    /**
     * Tema/eklenti dinleyicisi hata verirse yalnızca o dinleyici atlanır (sayfa düşmez), hata raporlanır.
     * Çekirdek dinleyicilerin hataları gizlenmez.
     */
    private function failed(string $hook, string $source, Throwable $e): void
    {
        if ($source === 'core') {
            throw $e;
        }

        report($e);
        Log::warning('Kanca dinleyicisi hata verdi', ['hook' => $hook, 'source' => $source, 'error' => $e->getMessage()]);
    }

    public static function render(mixed $output): string
    {
        return match (true) {
            $output === null, $output === false => '',
            $output instanceof View => $output->render(),
            $output instanceof Htmlable => $output->toHtml(),
            is_string($output), $output instanceof Stringable, is_int($output), is_float($output) => e((string) $output),
            default => '',
        };
    }

    /**
     * @param  list<array{callback: callable, priority: int, source: string, seq: int}>  $listeners
     * @return list<array{callback: callable, priority: int, source: string, seq: int}>
     */
    private function sorted(array $listeners): array
    {
        usort($listeners, fn (array $a, array $b): int => [$a['priority'], $a['seq']] <=> [$b['priority'], $b['seq']]);

        return $listeners;
    }

    private function warnUnknown(string $name, bool $filter, string $source): void
    {
        if (! HookCatalog::known($name, $filter) && ! app()->isProduction()) {
            Log::warning('Bilinmeyen kanca adı', ['hook' => $name, 'type' => $filter ? 'filter' : 'action', 'source' => $source]);
        }
    }
}
