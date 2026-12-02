<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Customer\Models\Customer;
use App\Domain\Legal\Actions\ConsentRecorder;
use App\Domain\Shared\Validation\TurkishIds;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

/** Profil güncelleme. E-posta değişirse mevcut şifre istenir, doğrulama sıfırlanır ve yeni adrese bağlantı gider. */
class UpdateCustomerProfile implements UpdatesUserProfileInformation
{
    /** @param array<string, mixed> $input */
    public function update(Customer $user, array $input): void
    {
        $input['email'] = mb_strtolower(trim((string) ($input['email'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ''));
        $input['phone'] = $phone === '' ? null : (TurkishIds::normalizePhone($phone) ?? $phone);
        $emailChanged = $input['email'] !== $user->email;

        $data = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('customers', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'regex:/^\+90[2-5]\d{9}$/'],
            'current_password' => [$emailChanged ? 'required' : 'nullable', 'current_password:customer'],
            'marketing' => ['nullable', 'boolean'],
        ], [
            'current_password.current_password' => __('Mevcut şifreniz hatalı.'),
            'email.unique' => __('Bu e-posta adresi kullanılamıyor.'),
        ], ['first_name' => __('ad'), 'last_name' => __('soyad'), 'email' => __('e-posta'), 'phone' => __('telefon'), 'current_password' => __('mevcut şifre')])
            ->validateWithBag('updateProfileInformation');

        $marketing = (bool) ($data['marketing'] ?? false);
        if ($marketing !== ($user->marketing_opt_in_at !== null)) {
            resolve(ConsentRecorder::class)->record('commercial_email', $marketing ? 'granted' : 'withdrawn', 'account', $user->id, $user->email, request()->ip());
        }
        $user->forceFill([
            'first_name' => strip_tags($data['first_name']),
            'last_name' => strip_tags($data['last_name']),
            'phone' => $data['phone'],
            'marketing_opt_in_at' => $marketing ? ($user->marketing_opt_in_at ?? now()) : null,
        ]);

        if ($emailChanged) {
            $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
            $user->sendEmailVerificationNotification();
            activity('customers')->performedOn($user)->log('E-posta değiştirildi');

            return;
        }

        $user->save();
    }
}
