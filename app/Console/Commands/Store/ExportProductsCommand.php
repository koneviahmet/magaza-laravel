<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Domain\Catalog\Actions\ExportProductsAction;
use App\Domain\Catalog\Enums\ProductStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Ürünleri içe aktarmayla aynı kolonlarla CSV\'ye yazar (düzenleyip store:import-products ile geri yükleyin).')]
#[Signature('store:export-products {file : Yazılacak CSV} {--status= : draft, published veya archived} {--force : Var olan dosyanın üzerine yaz}')]
class ExportProductsCommand extends Command
{
    public function handle(ExportProductsAction $export): int
    {
        $file = (string) $this->argument('file');
        $status = $this->option('status') !== null ? ProductStatus::tryFrom((string) $this->option('status')) : null;

        if ($this->option('status') !== null && ! $status instanceof ProductStatus) {
            $this->components->error('Geçersiz durum: draft, published veya archived.');

            return self::FAILURE;
        }
        if (file_exists($file) && ! $this->option('force')) {
            $this->components->error("Dosya zaten var: {$file} (--force)");

            return self::FAILURE;
        }

        $handle = fopen($file, 'wb');
        if ($handle === false) {
            $this->components->error("Yazılamadı: {$file}");

            return self::FAILURE;
        }

        try {
            $rows = $export->handle($handle, $status);
        } finally {
            fclose($handle);
        }

        $this->components->info("{$rows} satır yazıldı: {$file}");

        return self::SUCCESS;
    }
}
