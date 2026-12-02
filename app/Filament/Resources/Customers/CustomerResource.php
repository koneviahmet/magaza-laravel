<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers;

use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Domain\Order\Models\Order;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Müşteriler (salt okunur + askıya alma). Şifre görüntüleme/atama YOK; yalnızca sıfırlama bağlantısı gönderilir.
 * Telefon, "müşterileri yönet" yetkisi olmayanlara maskeli gösterilir.
 */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'Müşteri';

    protected static ?string $pluralModelLabel = 'Müşteriler';

    protected static ?string $slug = 'musteriler';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ViewCustomers->value);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function maskPhone(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '—';
        }

        return Admin::user()?->can(Permissions::ManageCustomers->value) ? $phone : mb_substr($phone, 0, 5).' *** ** '.mb_substr($phone, -2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('orders'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('Ad soyad')->state(fn (Customer $record): string => $record->fullName())
                    ->searchable(['first_name', 'last_name']),
                TextColumn::make('email')->label('E-posta')->searchable()->copyable(),
                IconColumn::make('email_verified_at')->label('Doğrulandı')->boolean()->state(fn (Customer $record): bool => $record->email_verified_at !== null),
                TextColumn::make('status')->label('Durum')->badge(),
                TextColumn::make('orders_count')->label('Sipariş')->sortable(),
                TextColumn::make('last_login_at')->label('Son giriş')->since()->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label('Kayıt')->dateTime('d.m.Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Durum')->options(CustomerStatus::class),
                TernaryFilter::make('email_verified_at')->label('E-posta doğrulandı')->nullable(),
                TernaryFilter::make('marketing_opt_in_at')->label('Ticari ileti izni')->nullable(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Müşteri')->columnSpanFull()->columns(3)->schema([
                TextEntry::make('full_name')->label('Ad soyad')->state(fn (Customer $record): string => $record->fullName()),
                TextEntry::make('email')->label('E-posta')->copyable(),
                TextEntry::make('phone')->label('Telefon')->formatStateUsing(fn (?string $state): string => self::maskPhone($state))->placeholder('—'),
                TextEntry::make('status')->label('Durum')->badge(),
                TextEntry::make('email_verified_at')->label('E-posta doğrulama')->dateTime('d.m.Y H:i')->placeholder('Doğrulanmadı'),
                TextEntry::make('marketing_opt_in_at')->label('Ticari ileti izni')->dateTime('d.m.Y H:i')->placeholder('Yok'),
                TextEntry::make('created_at')->label('Kayıt')->dateTime('d.m.Y H:i'),
                TextEntry::make('last_login_at')->label('Son giriş')->dateTime('d.m.Y H:i')->placeholder('—'),
                TextEntry::make('deletion_requested_at')->label('Silme talebi')->dateTime('d.m.Y H:i')->placeholder('—'),
            ]),
            Section::make('Siparişler')->columnSpanFull()->schema([
                RepeatableEntry::make('orders')->hiddenLabel()->columns(4)->placeholder('Sipariş yok')
                    ->state(fn (Customer $record) => $record->orders()->latest('id')->limit(20)->get())
                    ->schema([
                        TextEntry::make('number')->label('No')->url(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record])),
                        TextEntry::make('placed_at')->label('Tarih')->dateTime('d.m.Y'),
                        TextEntry::make('status')->label('Durum')->badge(),
                        TextEntry::make('grand_total')->label('Tutar')->formatStateUsing(fn ($state): string => $state->format()),
                    ]),
            ]),
            Section::make('Adresler')->columnSpanFull()->collapsed()->schema([
                RepeatableEntry::make('addresses')->hiddenLabel()->columns(3)->placeholder('Adres yok')
                    ->state(fn (Customer $record) => $record->addresses()->with('province')->get())
                    ->schema([
                        TextEntry::make('label')->label('Ad')->placeholder('—'),
                        TextEntry::make('one_line')->label('Adres')->state(fn ($record): string => $record->oneLine())->columnSpan(2),
                    ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
