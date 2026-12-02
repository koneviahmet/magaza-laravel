<?php

declare(strict_types=1);

namespace App\Domain\Checkout\Data;

use App\Domain\Shared\Models\Province;

/** Doğrulanmış adres (teslimat veya fatura). */
final readonly class AddressData
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $phone,
        public int $provinceId,
        public string $provinceName,
        public string $districtName,
        public ?string $neighbourhoodName,
        public string $addressLine,
        public ?string $postalCode,
        public string $billingType = 'individual',
        public ?string $identityNumber = null,
        public ?string $companyName = null,
        public ?string $taxNumber = null,
        public ?string $taxOffice = null,
    ) {}

    /** @param array<string, mixed> $a  Doğrulanmış girdi (CheckoutRequest) */
    public static function fromArray(array $a): self
    {
        $provinceId = (int) $a['province_id'];

        return new self(
            firstName: self::clean($a['first_name'], 80),
            lastName: self::clean($a['last_name'], 80),
            phone: (string) $a['phone'],
            provinceId: $provinceId,
            provinceName: (string) (Province::query()->whereKey($provinceId)->value('name') ?? ''),
            districtName: self::clean($a['district'], 64),
            neighbourhoodName: isset($a['neighbourhood']) && $a['neighbourhood'] !== '' ? self::clean($a['neighbourhood'], 128) : null,
            addressLine: self::clean($a['address_line'], 500),
            postalCode: $a['postal_code'] ?? null,
            billingType: (string) ($a['billing_type'] ?? 'individual'),
            identityNumber: $a['identity_number'] ?? null,
            companyName: isset($a['company_name']) ? self::clean($a['company_name'], 200) : null,
            taxNumber: $a['tax_number'] ?? null,
            taxOffice: isset($a['tax_office']) ? self::clean($a['tax_office'], 100) : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $a */
    public static function fromStored(array $a): self
    {
        return new self(...$a);
    }

    public function fullName(): string
    {
        return trim("{$this->firstName} {$this->lastName}");
    }

    private static function clean(mixed $value, int $max): string
    {
        // Kontrol karakterlerini at, boşlukları sadeleştir.
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags((string) $value)) ?? '';

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 0, $max);
    }
}
