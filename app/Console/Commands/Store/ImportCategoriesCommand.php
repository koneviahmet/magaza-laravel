<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Domain\Catalog\Actions\ImportCategoryTreeAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Siteye özel kategori ağacını yükler (eksikleri ekler, var olanlara dokunmaz).')]
#[Signature('store:import-categories {--file= : Varsayılan sites/{STORE_CODE}/catalog/categories.php}')]
class ImportCategoriesCommand extends Command
{
    public function handle(ImportCategoryTreeAction $import): int
    {
        $file = (string) ($this->option('file') ?: base_path('sites/'.config('store.code').'/catalog/categories.php'));

        if (! is_file($file)) {
            $this->components->error("Dosya bulunamadı: {$file}");

            return self::FAILURE;
        }

        $tree = require $file;
        if (! is_array($tree)) {
            $this->components->error('Dosya bir dizi döndürmeli.');

            return self::FAILURE;
        }

        $stats = $import->handle(array_values($tree));
        $this->components->info("Kategoriler: {$stats['created']} eklendi, {$stats['existing']} zaten vardı.");

        return self::SUCCESS;
    }
}
