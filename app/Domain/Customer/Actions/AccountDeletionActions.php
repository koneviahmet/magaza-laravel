<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Domain\Order\Enums\OrderStatus;
use App\Settings\CustomerSettings;
use Illuminate\Support\Facades\DB;

/**
 * Hesap silme (KVKK): talep → bekleme süresi (iptal edilebilir) → anonimleştirme.
 * Siparişler yasal saklama yükümlülüğü nedeniyle silinmez; müşteri bağı koparılır (K-050).
 */
final class AccountDeletionActions
{
    /** Açık (tamamlanmamış) sipariş varken silme talebi alınmaz. */
    public function blockingOrders(Customer $customer): int
    {
        return $customer->orders()->whereIn('status', [
            OrderStatus::PendingPayment, OrderStatus::Confirmed, OrderStatus::OnHold, OrderStatus::Preparing, OrderStatus::Shipped,
        ])->count();
    }

    public function request(Customer $customer): void
    {
        if ($this->blockingOrders($customer) > 0) {
            throw new \DomainException(__('Tamamlanmamış siparişiniz varken hesabınızı silemezsiniz. Sipariş tamamlandıktan sonra tekrar deneyin.'));
        }

        DB::transaction(function () use ($customer): void {
            $now = now();
            $customer->forceFill(['status' => CustomerStatus::PendingDeletion, 'deletion_requested_at' => $now])->save();
            DB::table('customer_deletion_requests')->insert([
                'customer_ref' => $customer->uuid,
                'requested_at' => $now,
                'scheduled_for' => $now->copy()->addDays(resolve(CustomerSettings::class)->deletion_grace_days),
            ]);
            activity('customers')->performedOn($customer)->log('Hesap silme talebi');
        });
    }

    public function cancel(Customer $customer): void
    {
        if ($customer->status !== CustomerStatus::PendingDeletion) {
            return;
        }

        DB::transaction(function () use ($customer): void {
            $customer->forceFill(['status' => CustomerStatus::Active, 'deletion_requested_at' => null])->save();
            DB::table('customer_deletion_requests')->where('customer_ref', $customer->uuid)
                ->whereNull('completed_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
            activity('customers')->performedOn($customer)->log('Hesap silme talebi iptal edildi');
        });
    }

    /** Bekleme süresi dolan hesapları anonimleştirir (zamanlanmış görev). */
    public function processDue(): int
    {
        $refs = DB::table('customer_deletion_requests')->whereNull('completed_at')->whereNull('cancelled_at')
            ->where('scheduled_for', '<=', now())->pluck('customer_ref');

        $done = 0;
        foreach (Customer::query()->whereIn('uuid', $refs)->where('status', CustomerStatus::PendingDeletion)->get() as $customer) {
            if ($this->blockingOrders($customer) > 0) {
                continue; // bu arada sipariş açıldıysa bekle
            }
            $this->anonymize($customer);
            $done++;
        }

        return $done;
    }

    public function anonymize(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $customer->addresses()->delete();
            $customer->wishlist()->delete();
            $customer->carts()->where('status', CartStatus::Active)->update(['status' => CartStatus::Abandoned->value, 'customer_id' => null]);
            $customer->orders()->update(['customer_id' => null]); // sipariş kayıtları (kopyalanmış fatura bilgisi) saklanır
            DB::table('product_reviews')->where('customer_id', $customer->id)->update(['customer_id' => null, 'author_email' => null]);

            $customer->forceFill([
                'first_name' => 'Silinmiş',
                'last_name' => 'Müşteri',
                'email' => "deleted+{$customer->uuid}@invalid",
                'phone' => null,
                'password' => null,
                'remember_token' => null,
                'marketing_opt_in_at' => null,
                'status' => CustomerStatus::Anonymized,
                'anonymized_at' => now(),
            ])->save();

            DB::table('customer_deletion_requests')->where('customer_ref', $customer->uuid)
                ->whereNull('completed_at')->whereNull('cancelled_at')->update(['completed_at' => now()]);

            activity('customers')->performedOn($customer)->log('Hesap anonimleştirildi');
        });
    }
}
