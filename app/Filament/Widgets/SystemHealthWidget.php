<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Support\Admin;
use App\Support\Auth\Permissions;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class SystemHealthWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Sistem';

    public static function canView(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ViewSystem->value);
    }

    protected function getStats(): array
    {
        $failed = rescue(fn (): int => DB::table('failed_jobs')->count(), 0, report: false);
        $pending = rescue(fn (): int => Queue::size(), null, report: false);

        return [
            Stat::make('Bekleyen iş', $pending === null ? 'Bilinmiyor' : (string) $pending)
                ->description('Kuyruk: '.config('queue.default')),
            Stat::make('Başarısız iş', (string) $failed)->color($failed > 0 ? 'danger' : 'success'),
            Stat::make('Önbellek', (string) config('cache.default'))
                ->description('PHP '.PHP_VERSION.' · Laravel '.app()->version()),
        ];
    }
}
