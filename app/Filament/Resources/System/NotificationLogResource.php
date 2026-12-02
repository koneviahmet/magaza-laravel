<?php

declare(strict_types=1);

namespace App\Filament\Resources\System;

use App\Domain\Notification\Models\NotificationLog;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Bildirim gönderim kaydı (salt okunur, alıcılar maskeli). */
class NotificationLogResource extends Resource
{
    protected static ?string $model = NotificationLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?string $modelLabel = 'Gönderim kaydı';

    protected static ?string $pluralModelLabel = 'Bildirim kayıtları';

    protected static ?string $slug = 'bildirim-kayitlari';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ViewActivity->value);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i:s')->sortable(),
                TextColumn::make('code')->label('Bildirim')->searchable(),
                TextColumn::make('channel')->label('Kanal')->badge(),
                TextColumn::make('recipient_masked')->label('Alıcı'),
                TextColumn::make('status')->label('Durum')->badge()->color(fn (string $state): string => $state === 'sent' ? 'success' : 'danger'),
                TextColumn::make('error')->label('Hata')->limit(60)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Durum')->options(['sent' => 'Gönderildi', 'failed' => 'Başarısız']),
                SelectFilter::make('channel')->label('Kanal')->options(['mail' => 'E-posta', 'sms' => 'SMS']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListNotificationLogs::route('/')];
    }
}
