<?php

declare(strict_types=1);

namespace App\Domain\Customer\Models;

use App\Domain\Checkout\Data\AddressData;
use App\Domain\Shared\Models\Province;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Adres defteri kaydı. Siparişe kopyalanır (sipariş adresi bundan bağımsızdır).
 *
 * @property int $id
 * @property int $customer_id
 * @property string|null $label
 * @property string $first_name
 * @property string $last_name
 * @property string $phone
 * @property int $province_id
 * @property string $district
 * @property string|null $neighbourhood
 * @property string $address_line
 * @property string|null $postal_code
 * @property string $billing_type
 * @property string|null $identity_number
 * @property string|null $company_name
 * @property string|null $tax_office
 * @property string|null $tax_number
 * @property bool $is_default
 */
#[Guarded(['*'])]
class CustomerAddress extends Model
{
    protected $attributes = ['billing_type' => 'individual', 'is_default' => false];

    protected function casts(): array
    {
        return ['identity_number' => 'encrypted', 'is_default' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function oneLine(): string
    {
        return collect([$this->address_line, $this->neighbourhood, $this->district.' / '.$this->province?->name])->filter()->implode(', ');
    }

    /**
     * Ödeme formunu doldurmak için (checkout alan adlarıyla).
     *
     * @return array<string, mixed>
     */
    public function toCheckoutInput(): array
    {
        return [
            'first_name' => $this->first_name, 'last_name' => $this->last_name, 'phone' => $this->phone,
            'province_id' => $this->province_id, 'district' => $this->district, 'neighbourhood' => $this->neighbourhood,
            'address_line' => $this->address_line, 'postal_code' => $this->postal_code, 'billing_type' => $this->billing_type,
            'identity_number' => $this->identity_number, 'company_name' => $this->company_name,
            'tax_office' => $this->tax_office, 'tax_number' => $this->tax_number,
        ];
    }

    /** @return array<string, mixed> */
    public static function fromData(AddressData $data): array
    {
        return [
            'first_name' => $data->firstName, 'last_name' => $data->lastName, 'phone' => $data->phone,
            'province_id' => $data->provinceId, 'district' => $data->districtName, 'neighbourhood' => $data->neighbourhoodName,
            'address_line' => $data->addressLine, 'postal_code' => $data->postalCode, 'billing_type' => $data->billingType,
            'identity_number' => $data->identityNumber, 'company_name' => $data->companyName,
            'tax_office' => $data->taxOffice, 'tax_number' => $data->taxNumber,
        ];
    }
}
