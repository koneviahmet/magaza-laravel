<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Customer\Models\Customer;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetCustomerPassword implements ResetsUserPasswords
{
    /** @param array<string, mixed> $input */
    public function reset(Customer $user, array $input): void
    {
        Validator::make($input, ['password' => ['required', 'string', Password::defaults(), 'confirmed']], [], ['password' => __('şifre')])->validate();

        // "Beni hatırla" belirteci de yenilenir: eski cihazlardaki kalıcı oturumlar düşer.
        $user->forceFill(['password' => $input['password'], 'remember_token' => Str::random(60)])->save();
        activity('customers')->performedOn($user)->log('Şifre sıfırlandı');
    }
}
