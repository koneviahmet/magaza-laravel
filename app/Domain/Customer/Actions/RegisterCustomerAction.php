<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Legal\Actions\ConsentRecorder;
use Illuminate\Support\Facades\DB;

/** Yeni müşteri. Doğrulama e-postası `Registered` olayıyla (Fortify) gider. */
final class RegisterCustomerAction
{
    public function handle(string $firstName, string $lastName, string $email, string $password, bool $marketingOptIn): Customer
    {
        return DB::transaction(function () use ($firstName, $lastName, $email, $password, $marketingOptIn): Customer {
            $customer = new Customer([
                'first_name' => $this->clean($firstName),
                'last_name' => $this->clean($lastName),
                'email' => mb_strtolower(trim($email)),
                'password' => $password,
            ]);
            // Ticari ileti izni: ayrı ve işaretsiz kutu; zamanı kayıt altında (Faz 13'te İYS'ye bildirilecek).
            $customer->forceFill(['marketing_opt_in_at' => $marketingOptIn ? now() : null])->save();

            activity('customers')->performedOn($customer)->log('Müşteri kaydı');

            $consents = resolve(ConsentRecorder::class);
            $consents->record('privacy_notice', 'acknowledged', 'registration', $customer->id, $customer->email, request()->ip());
            if ($marketingOptIn) {
                $consents->record('commercial_email', 'granted', 'registration', $customer->id, $customer->email, request()->ip());
            }

            return $customer;
        });
    }

    private function clean(string $value): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? ''), 0, 80);
    }
}
