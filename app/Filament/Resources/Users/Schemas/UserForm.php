<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Support\Admin;
use App\Http\Middleware\SetPanelLocale;
use App\Models\User;
use App\Support\Auth\Roles;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Hesap')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Ad soyad')->required()->maxLength(100),
                    TextInput::make('email')->label('E-posta')->email()->required()->maxLength(190)
                        ->unique(User::class, 'email', ignoreRecord: true),
                    Select::make('role')
                        ->label('Rol')
                        ->options(fn (): array => Roles::options(Admin::user()))
                        ->required()
                        ->native(false)
                        ->helperText('Yönetici ve Süper Admin rollerini yalnızca Süper Admin atayabilir.'),
                    Select::make('locale')
                        ->label('Panel dili')
                        ->options(array_combine(SetPanelLocale::SUPPORTED, ['Türkçe', 'English']))
                        ->default('tr')
                        ->required(),
                    Toggle::make('is_active')->label('Aktif')->default(true)
                        ->helperText('Pasif yöneticiler panele giremez. Yöneticiler silinmez, pasifleştirilir.'),
                ]),
            Section::make('Şifre')
                ->description('Boş bırakırsanız kullanıcı "Şifremi unuttum" ile kendi şifresini belirler.')
                ->visibleOn('create')
                ->schema([
                    TextInput::make('password')->label('Şifre')->password()->revealable()
                        ->rule(Password::defaults())->maxLength(255),
                ]),
        ]);
    }
}
