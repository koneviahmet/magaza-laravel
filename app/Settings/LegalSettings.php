<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Satıcı bilgileri (sözleşmeler, alt bilgi), KVKK iletişimi ve saklama süreleri. */
class LegalSettings extends Settings
{
    public ?string $company_title;

    public ?string $mersis_number;

    public ?string $tax_office;

    public ?string $tax_number;

    public ?string $kep_address;

    public ?string $address;

    public ?string $trade_registry_number = null;

    /** Elektronik Ticaret Bilgi Sistemi kayıt numarası */
    public ?string $etbis_number = null;

    /** KVKK başvuruları ve veri sorumlusu iletişimi */
    public ?string $kvkk_contact_email = null;

    public bool $show_seller_info_in_footer;

    public int $retention_contact_messages_days;

    public int $retention_abandoned_carts_days;

    public int $retention_checkout_sessions_days;

    public int $dsr_response_days;

    public static function group(): string
    {
        return 'legal';
    }
}
