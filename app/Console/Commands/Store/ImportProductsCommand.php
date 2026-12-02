<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Domain\Catalog\Actions\ImportProductsAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** Toplu ürün yükleme. Önce --dry-run ile denetleyin; kolonlar docs/LAUNCH.md'de. */
#[Description('CSV\'den ürün ekler/günceller (SKU ile eşleşir). Önce --dry-run ile deneyin.')]
#[Signature('store:import-products
    {file? : CSV dosyası (; veya , ayraçlı, UTF-8)}
    {--images= : Görsel klasörü (images kolonu ya da SKU.jpg, SKU-2.jpg eşleşmesi)}
    {--dry-run : Hiçbir şey yazmadan denetle}
    {--publish : Tüm satırları yayınla (aksi hâlde publish kolonu belirler)}
    {--template= : Boş şablon CSV\'yi bu yola yaz ve çık}')]
class ImportProductsCommand extends Command
{
    public function handle(ImportProductsAction $import): int
    {
        if (filled($template = $this->option('template'))) {
            if (file_exists((string) $template)) {
                $this->components->error("Dosya zaten var: {$template}");

                return self::FAILURE;
            }
            file_put_contents((string) $template, "\xEF\xBB\xBF".ImportProductsAction::templateHeader().PHP_EOL);
            $this->components->info("Şablon yazıldı: {$template}");

            return self::SUCCESS;
        }

        $file = (string) $this->argument('file');
        if ($file === '') {
            $this->components->error('CSV dosyası belirtin veya --template kullanın.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        try {
            $report = $import->handle($file, $dryRun, $this->option('images') ?: null, (bool) $this->option('publish'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($report['errors'] !== []) {
            $this->table(['Satır', 'SKU', 'Hata'], array_map(fn (array $e): array => [$e['line'], $e['sku'], $e['message']], $report['errors']));
        }
        if ($report['warnings'] !== []) {
            $this->table(['Satır', 'SKU', 'Uyarı'], array_map(fn (array $w): array => [$w['line'], $w['sku'], $w['message']], $report['warnings']));
        }

        $prefix = $dryRun ? 'Deneme (hiçbir şey yazılmadı): ' : '';
        $this->components->info("{$prefix}{$report['created']} yeni, {$report['updated']} güncellendi, {$report['published']} yayınlandı, {$report['failed']} hatalı.");

        return $report['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
