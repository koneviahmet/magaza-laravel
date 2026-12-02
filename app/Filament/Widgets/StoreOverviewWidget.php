<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Settings\GeneralSettings;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Mağazanın temel durumu — gerçek ayarlardan. Satış widget'ları Faz 8'de eklenecek. */
class StoreOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Mağaza';

    protected function getStats(): array
    {
        $store = store();
        $maintenance = resolve(GeneralSettings::class)->maintenance_mode;

        return [
            Stat::make('Mağaza', $store->name())->description($store->tagline() ?? 'Slogan girilmemiş'),
            Stat::make('Para birimi', $store->currency()->label())->description('Tema: '.$store->theme()),
            Stat::make('Durum', $maintenance ? 'Bakımda' : 'Yayında')
                ->color($maintenance ? 'warning' : 'success')
                ->description('Diller: '.implode(', ', $store->locales())),
        ];
    }
}
