<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class CheckoutSettings extends Settings
{
    public bool $require_phone;

    /** off | optional | required */
    public string $collect_identity_number;

    public bool $gift_wrap_enabled;

    /** Kuruş, KDV dahil */
    public int $gift_wrap_fee;

    public int $gift_wrap_vat_rate;

    public bool $order_note_enabled;

    public int $max_quantity_per_line;

    public int $max_lines_per_cart;

    /** Ödeme bekleyen siparişte stok rezervasyon süresi */
    public int $reservation_minutes;

    /** Kuruş, KDV dahil; 0 = sınır yok */
    public int $min_order_amount;

    public static function group(): string
    {
        return 'checkout';
    }
}
