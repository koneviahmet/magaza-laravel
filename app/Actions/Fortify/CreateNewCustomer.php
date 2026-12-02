<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Customer\Actions\RegisterCustomerAction;
use App\Domain\Customer\Models\Customer;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/** Fortify kayıt adımı → doğrulama + Domain Action. */
class CreateNewCustomer implements CreatesNewUsers
{
    /** @param array<string, mixed> $input */
    public function create(array $input): Customer
    {
        $input['email'] = mb_strtolower(trim((string) ($input['email'] ?? '')));

        $data = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', app()->isProduction() ? 'email:rfc,dns' : 'email:rfc', 'max:190',
                Rule::unique('customers', 'email')],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'accept_privacy' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
        ], [
            'email.unique' => __('Bu e-posta adresiyle kayıt olunamıyor. Hesabınız varsa giriş yapın veya şifrenizi sıfırlayın.'),
        ], [
            'first_name' => __('ad'), 'last_name' => __('soyad'), 'email' => __('e-posta'), 'password' => __('şifre'),
            'accept_privacy' => __('aydınlatma metni'),
        ])->validate();

        return resolve(RegisterCustomerAction::class)->handle(
            $data['first_name'], $data['last_name'], $data['email'], $data['password'], (bool) ($data['marketing'] ?? false),
        );
    }
}
