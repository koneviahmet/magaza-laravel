<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Checkout\Data\AddressData;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAddress;
use Illuminate\Support\Facades\DB;

/** Adres ekler/günceller. Adres her zaman müşterinin ilişkisi üzerinden bulunur (IDOR). */
final class SaveAddressAction
{
    public const int MAX_ADDRESSES = 20;

    public function handle(Customer $customer, AddressData $data, ?string $label, bool $makeDefault, ?int $addressId = null): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $data, $label, $makeDefault, $addressId): CustomerAddress {
            $address = $addressId !== null
                ? $customer->addresses()->lockForUpdate()->findOrFail($addressId)
                : new CustomerAddress;

            if (! $address->exists && $customer->addresses()->count() >= self::MAX_ADDRESSES) {
                throw new \DomainException(__('En fazla :n adres kaydedebilirsiniz.', ['n' => self::MAX_ADDRESSES]));
            }

            $first = ! $customer->addresses()->exists();
            $address->forceFill([
                ...CustomerAddress::fromData($data),
                'customer_id' => $customer->id,
                'label' => $label !== null && trim($label) !== '' ? mb_substr(strip_tags(trim($label)), 0, 40) : null,
            ])->save();

            if ($makeDefault || $first) {
                $this->makeDefault($customer, $address);
            }

            return $address;
        });
    }

    public function makeDefault(Customer $customer, CustomerAddress $address): void
    {
        $customer->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
        $address->forceFill(['is_default' => true])->save();
    }

    public function delete(Customer $customer, int $addressId): void
    {
        DB::transaction(function () use ($customer, $addressId): void {
            $address = $customer->addresses()->findOrFail($addressId);
            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault && ($next = $customer->addresses()->latest('id')->first()) !== null) {
                $this->makeDefault($customer, $next);
            }
        });
    }
}
