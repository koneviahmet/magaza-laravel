<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Customer\Models\Customer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateCustomerPassword implements UpdatesUserPasswords
{
    /** @param array<string, mixed> $input */
    public function update(Customer $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:customer'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], ['current_password.current_password' => __('Mevcut şifreniz hatalı.')], ['password' => __('yeni şifre'), 'current_password' => __('mevcut şifre')])
            ->validateWithBag('updatePassword');

        $user->forceFill(['password' => $input['password'], 'remember_token' => Str::random(60)])->save();
        // Diğer cihazlardaki oturumlar kapatılır (bu oturum açık kalır).
        Auth::guard('customer')->logoutOtherDevices($input['password']);
        activity('customers')->performedOn($user)->log('Şifre değiştirildi');
    }
}
