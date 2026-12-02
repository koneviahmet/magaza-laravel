<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ReviewStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductReview;
use App\Filament\Support\Admin;
use App\Support\Auth\Permissions;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CatalogOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Katalog';

    public static function canView(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageCatalog->value);
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Yayındaki ürün', (string) Product::query()->published()->count()),
            Stat::make('Taslak', (string) Product::query()->where('status', ProductStatus::Draft)->count()),
            Stat::make('Tükenen', (string) Product::query()->published()->where('in_stock', false)->count())->color('danger'),
            Stat::make('Onay bekleyen yorum', (string) ProductReview::query()->where('status', ReviewStatus::Pending)->count())->color('warning'),
        ];
    }
}
