<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Pages;

use App\Domain\Customer\Actions\SetCustomerStatusAction;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Support\Admin;
use App\Support\Auth\Permissions;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Password;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    /** Bilgi ekranı kaydı doğrudan okur; kişisel veriler Livewire durumuna konmaz. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        $manage = fn (): bool => (bool) Admin::user()?->can(Permissions::ManageCustomers->value);

        return [
            Action::make('suspend')->label('Askıya al')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn (Customer $record): bool => $manage() && $record->status === CustomerStatus::Active)
                ->schema([Textarea::make('reason')->label('Sebep (iç kayıt)')->required()->maxLength(500)])
                ->action(function (Customer $record, array $data): void {
                    resolve(SetCustomerStatusAction::class)->handle($record, false, Admin::user(), $data['reason']);
                    Notification::make()->title('Müşteri askıya alındı')->success()->send();
                }),
            Action::make('activate')->label('Etkinleştir')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->visible(fn (Customer $record): bool => $manage() && $record->status === CustomerStatus::Suspended)
                ->requiresConfirmation()
                ->action(function (Customer $record): void {
                    resolve(SetCustomerStatusAction::class)->handle($record, true, Admin::user());
                    Notification::make()->title('Müşteri etkinleştirildi')->success()->send();
                }),
            Action::make('resendVerification')->label('Doğrulama e-postası gönder')->icon(Heroicon::OutlinedEnvelope)
                ->visible(fn (Customer $record): bool => $manage() && $record->email_verified_at === null && $record->status === CustomerStatus::Active)
                ->requiresConfirmation()
                ->action(function (Customer $record): void {
                    $record->sendEmailVerificationNotification();
                    Notification::make()->title('Doğrulama e-postası gönderildi')->success()->send();
                }),
            Action::make('sendReset')->label('Şifre sıfırlama bağlantısı gönder')->icon(Heroicon::OutlinedKey)
                ->visible(fn (Customer $record): bool => $manage() && $record->status === CustomerStatus::Active)
                ->requiresConfirmation()->modalDescription('Müşterinin e-posta adresine şifre sıfırlama bağlantısı gider. Şifre panelde görülmez veya atanmaz.')
                ->action(function (Customer $record): void {
                    $status = Password::broker('customers')->sendResetLink(['email' => $record->email]);
                    Notification::make()->title($status === Password::RESET_LINK_SENT ? 'Bağlantı gönderildi' : __($status))
                        ->{$status === Password::RESET_LINK_SENT ? 'success' : 'warning'}()->send();
                }),
        ];
    }
}
