<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Support\Admin;
use App\Support\Auth\Permissions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Spatie\Activitylog\Models\Activity;

class LatestActivityWidget extends TableWidget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Son aktiviteler';

    public static function canView(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ViewActivity->value);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Activity::query()->with('causer')->latest('id')->limit(10))
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('Ne zaman')->since(),
                TextColumn::make('log_name')->label('Kayıt')->badge(),
                TextColumn::make('description')->label('Açıklama'),
                TextColumn::make('causer.name')->label('Yapan')->placeholder('Sistem'),
            ]);
    }
}
