<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Order\Models\Order;
use App\Settings\CustomerSettings;

/**
 * Doğrulanmış e-posta ile verilmiş misafir siparişlerini hesaba bağlar.
 * Yalnızca e-posta DOĞRULANDIKTAN sonra çalışır — başkasının e-postasıyla kayıt olup siparişlerini görmek engellenir.
 */
final class ClaimGuestOrdersAction
{
    public function handle(Customer $customer): int
    {
        if ($customer->email_verified_at === null || ! resolve(CustomerSettings::class)->claim_guest_orders) {
            return 0;
        }

        return Order::query()->whereNull('customer_id')->where('email', $customer->email)->update(['customer_id' => $customer->id]);
    }
}
