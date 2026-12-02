<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content;

use App\Domain\Content\Models\ContactMessage;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** İletişim formu mesajları (müşteri destek). Metin düz yazı olarak gösterilir. */
class ContactMessageResource extends Resource
{
    protected static ?string $model = ContactMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Customers;

    protected static ?string $modelLabel = 'İletişim mesajı';

    protected static ?string $pluralModelLabel = 'İletişim mesajları';

    protected static ?string $slug = 'iletisim-mesajlari';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ViewCustomers->value);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ContactMessage::query()->where('status', 'new')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('name')->label('Ad soyad'),
            TextEntry::make('email')->label('E-posta')->copyable(),
            TextEntry::make('phone')->label('Telefon')->placeholder('—'),
            TextEntry::make('order_number')->label('Sipariş no')->placeholder('—'),
            TextEntry::make('subject')->label('Konu')->columnSpanFull(),
            TextEntry::make('message')->label('Mesaj')->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line']),
            TextEntry::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $mark = fn (string $status): \Closure => function (ContactMessage $record) use ($status): void {
            $record->forceFill(['status' => $status, 'handled_by' => Admin::id()])->save();
        };

        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('name')->label('Ad')->searchable(),
                TextColumn::make('email')->label('E-posta')->searchable(),
                TextColumn::make('subject')->label('Konu')->limit(50),
                TextColumn::make('status')->label('Durum')->badge()->formatStateUsing(fn (string $state): string => ContactMessage::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => ['new' => 'warning', 'replied' => 'success', 'spam' => 'gray'][$state] ?? 'info'),
            ])
            ->filters([SelectFilter::make('status')->label('Durum')->options(ContactMessage::STATUSES)])
            ->recordActions([
                ViewAction::make()->after(fn (ContactMessage $record) => $record->status === 'new' ? $record->forceFill(['status' => 'read'])->save() : null),
                Action::make('replied')->label('Yanıtlandı')->icon(Heroicon::OutlinedCheck)->visible(fn (ContactMessage $r): bool => $r->status !== 'replied')->action($mark('replied')),
                Action::make('spam')->label('Spam')->icon(Heroicon::OutlinedNoSymbol)->color('gray')->visible(fn (ContactMessage $r): bool => $r->status !== 'spam')->action($mark('spam')),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageContactMessages::route('/')];
    }
}
