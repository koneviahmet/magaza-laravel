<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAddress;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderItem;

/**
 * KVKK bilgi talebi: müşterinin kendisine ait verileri (makine okunur JSON).
 * Yalnızca bu müşterinin ilişkileri üzerinden okunur; şifre, token, iç notlar dahil edilmez.
 */
final class ExportCustomerDataAction
{
    /** @return array<string, mixed> */
    public function handle(Customer $customer): array
    {
        activity('customers')->performedOn($customer)->log('Veri indirme');

        return [
            'generated_at' => now()->toIso8601String(),
            'store' => store()->name(),
            'profile' => [
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'email_verified_at' => $customer->email_verified_at?->toIso8601String(),
                'marketing_opt_in_at' => $customer->marketing_opt_in_at?->toIso8601String(),
                'created_at' => $customer->created_at?->toIso8601String(),
            ],
            'addresses' => $customer->addresses()->with('province')->get()->map(fn (CustomerAddress $a): array => [
                'label' => $a->label, 'name' => trim("{$a->first_name} {$a->last_name}"), 'phone' => $a->phone,
                'address' => $a->oneLine(), 'postal_code' => $a->postal_code, 'billing_type' => $a->billing_type,
                'identity_number' => $a->identity_number, 'company_name' => $a->company_name,
                'tax_office' => $a->tax_office, 'tax_number' => $a->tax_number,
            ])->all(),
            'orders' => $customer->orders()->with('items')->latest('id')->get()->map(fn (Order $o): array => [
                'number' => $o->number,
                'placed_at' => $o->placed_at->toIso8601String(),
                'status' => $o->status->value,
                'total' => $o->grand_total->format(),
                'email' => $o->email,
                'phone' => $o->phone,
                'items' => $o->items->map(fn (OrderItem $i): array => ['name' => $i->name, 'variant' => $i->variant_label, 'quantity' => $i->quantity, 'total' => $i->line_total->format()])->all(),
            ])->all(),
            'wishlist' => $customer->wishlist()->with('product')->get()->map(fn ($w): ?string => $w->product?->getTranslation('name', 'tr'))->filter()->values()->all(),
        ];
    }
}
