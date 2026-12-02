<?php

declare(strict_types=1);

namespace App\Filament\Resources\Activities;

use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\Activities\Pages\ViewActivity;
use App\Filament\Support\NavigationGroup;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/** Denetim izi — salt okunur: oluştur/düzenle/sil eylemi bilerek tanımlanmaz. */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Aktivite';

    protected static ?string $pluralModelLabel = 'Aktivite kaydı';

    protected static ?string $slug = 'aktivite';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('causer'))
            ->columns([
                TextColumn::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('log_name')->label('Kayıt')->badge(),
                TextColumn::make('description')->label('Açıklama')->searchable()->wrap(),
                TextColumn::make('causer.name')->label('Yapan')->placeholder('Sistem'),
                TextColumn::make('subject_type')->label('Konu')
                    ->formatStateUsing(fn (?string $state, Activity $record): string => $state ? class_basename($state).' #'.$record->subject_id : '—'),
            ])
            ->filters([
                SelectFilter::make('log_name')->label('Kayıt türü')
                    ->options(fn (): array => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name', 'log_name')->filter()->all()),
                SelectFilter::make('causer_id')->label('Yapan')
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $data['value'])
                        : $query),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label('Başlangıç'),
                        DatePicker::make('until')->label('Bitiş'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextEntry::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i:s'),
                TextEntry::make('log_name')->label('Kayıt')->badge(),
                TextEntry::make('causer.name')->label('Yapan')->placeholder('Sistem'),
                TextEntry::make('description')->label('Açıklama')->columnSpanFull(),
                TextEntry::make('subject_type')->label('Konu')->placeholder('—')
                    ->formatStateUsing(fn (?string $state, Activity $record): string => $state ? class_basename($state).' #'.$record->subject_id : '—'),
                TextEntry::make('event')->label('Olay')->placeholder('—'),
            ]),
            Section::make('Değişiklikler')->columns(2)->columnSpanFull()->schema([
                KeyValueEntry::make('properties.old')->label('Eski değerler')->placeholder('—'),
                KeyValueEntry::make('properties.attributes')->label('Yeni değerler')->placeholder('—'),
                KeyValueEntry::make('other_properties')->label('Diğer bilgiler')->placeholder('—')
                    ->state(fn (Activity $record): array => collect($record->properties?->except(['old', 'attributes'])->all() ?? [])
                        ->map(fn (mixed $v): string => is_scalar($v) || $v === null ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE))
                        ->all())
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'view' => ViewActivity::route('/{record}'),
        ];
    }
}
