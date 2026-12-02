<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Models\User;
use Illuminate\Support\Str;

/** Yönetici: müşteriyi askıya al / yeniden etkinleştir. Askıda hesabın açık oturumları sonraki istekte düşer. */
final class SetCustomerStatusAction
{
    public function handle(Customer $customer, bool $active, User $by, ?string $reason = null): void
    {
        if ($customer->status === CustomerStatus::Anonymized) {
            throw new \DomainException('Silinmiş hesap değiştirilemez.');
        }

        $customer->forceFill([
            'status' => $active ? CustomerStatus::Active : CustomerStatus::Suspended,
            'remember_token' => $active ? $customer->remember_token : Str::random(60),
        ])->save();

        activity('customers')->causedBy($by)->performedOn($customer)
            ->withProperties(['reason' => $reason])->log($active ? 'Müşteri etkinleştirildi' : 'Müşteri askıya alındı');
    }
}
