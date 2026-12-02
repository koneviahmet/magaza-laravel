<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use App\Domain\Administration\Actions\ResetAdminTwoFactorAction;
use App\Domain\Administration\Actions\SetAdminUserActiveAction;
use App\Domain\Administration\Exceptions\AdminUserException;
use App\Filament\Support\Admin;
use App\Models\User;
use App\Support\Auth\Roles;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Ad soyad')->searchable()->sortable(),
                TextColumn::make('email')->label('E-posta')->searchable()->copyable(),
                TextColumn::make('roles.name')->label('Rol')->badge()
                    ->formatStateUsing(fn (string $state): string => Roles::tryFrom($state)?->label() ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        Roles::SuperAdmin->value => 'danger',
                        Roles::Admin->value => 'warning',
                        default => 'gray',
                    }),
                IconColumn::make('two_factor')->label('2FA')->boolean()
                    ->state(fn (User $record): bool => $record->hasTwoFactorEnabled()),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('last_login_at')->label('Son giriş')->since()->sortable()->placeholder('Hiç'),
            ])
            ->filters([
                SelectFilter::make('role')->label('Rol')
                    ->options(Roles::options())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('roles', fn (Builder $q): Builder => $q->where('name', $data['value']))
                        : $query),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('deactivate')
                        ->label('Pasifleştir')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (User $record): bool => $record->is_active && (bool) Admin::user()?->can('update', $record))
                        ->action(fn (User $record) => self::run(fn () => resolve(SetAdminUserActiveAction::class)->handle($record, false, Admin::user()), 'Yönetici pasifleştirildi')),
                    Action::make('activate')
                        ->label('Aktifleştir')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->visible(fn (User $record): bool => ! $record->is_active && (bool) Admin::user()?->can('update', $record))
                        ->action(fn (User $record) => self::run(fn () => resolve(SetAdminUserActiveAction::class)->handle($record, true, Admin::user()), 'Yönetici aktifleştirildi')),
                    Action::make('resetTwoFactor')
                        ->label('2FA sıfırla')
                        ->icon(Heroicon::OutlinedKey)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('Kullanıcı bir sonraki girişte doğrulama uygulamasını yeniden kurmak zorunda kalır.')
                        ->visible(fn (User $record): bool => $record->hasTwoFactorEnabled() && (bool) Admin::user()?->isSuperAdmin())
                        ->action(fn (User $record) => self::run(fn () => resolve(ResetAdminTwoFactorAction::class)->handle($record, Admin::user()), '2FA sıfırlandı')),
                ]),
            ]);
    }

    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->title($success)->success()->send();
        } catch (AdminUserException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
