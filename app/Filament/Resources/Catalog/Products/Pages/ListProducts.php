<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Products\Pages;

use App\Domain\Catalog\Actions\ExportProductsAction;
use App\Filament\Resources\Catalog\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('CSV indir')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn (): StreamedResponse => response()->streamDownload(
                    function (): void {
                        $out = fopen('php://output', 'wb');
                        if ($out !== false) {
                            resolve(ExportProductsAction::class)->handle($out);
                            fclose($out);
                        }
                    },
                    'urunler-'.now()->format('Y-m-d-His').'.csv',
                    ['Content-Type' => 'text/csv; charset=UTF-8'],
                )),
            CreateAction::make(),
        ];
    }
}
