<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Adres kopyası — il/ilçe metin olarak saklanır, kaynak veri değişse de bozulmaz.
 *
 * @property string $first_name
 * @property string $last_name
 * @property string $phone
 * @property string $province_name
 * @property string $district_name
 * @property string $address_line
 * @property string|null $billing_type
 * @property string|null $company_name
 * @property string|null $tax_number
 * @property string|null $tax_office
 */
#[Guarded(['*'])]
#[Hidden(['identity_number'])]
class OrderAddress extends Model
{
    protected function casts(): array
    {
        return ['identity_number' => 'encrypted', 'is_e_invoice_payer' => 'boolean'];
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function oneLine(): string
    {
        return "{$this->address_line}, {$this->district_name} / {$this->province_name}";
    }
}
