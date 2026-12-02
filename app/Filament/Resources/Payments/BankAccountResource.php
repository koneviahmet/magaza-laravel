<?php

declare(strict_types=1);

namespace App\Filament\Resources\Payments;

use App\Domain\Payment\Models\BankAccount;
use App\Filament\Resources\Payments\Pages\ManageBankAccounts;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Havale/EFT için banka hesapları. IBAN mod-97 ile doğrulanır. */
class BankAccountResource extends Resource
{
    protected static ?string $model = BankAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'Banka hesabı';

    protected static ?string $pluralModelLabel = 'Banka hesapları';

    protected static ?string $slug = 'banka-hesaplari';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManagePayments->value);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('bank_name')->label('Banka')->required()->maxLength(100),
            TextInput::make('account_holder')->label('Hesap sahibi')->required()->maxLength(200),
            TextInput::make('iban')->label('IBAN')->required()->maxLength(34)->placeholder('TR00 0000 0000 0000 0000 0000 00')
                ->dehydrateStateUsing(fn (?string $state): string => strtoupper(preg_replace('/\s+/', '', (string) $state) ?? ''))
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (! BankAccount::isValidIban((string) $value)) {
                        $fail('Geçerli bir TR IBAN girin.');
                    }
                }),
            TextInput::make('branch')->label('Şube')->maxLength(100),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->reorderable('sort_order')
            ->columns([
                TextColumn::make('bank_name')->label('Banka'),
                TextColumn::make('account_holder')->label('Hesap sahibi'),
                TextColumn::make('iban')->label('IBAN')->formatStateUsing(fn (BankAccount $record): string => $record->formattedIban())->fontFamily('mono'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBankAccounts::route('/')];
    }
}
