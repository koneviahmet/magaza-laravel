<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Exceptions;

use DomainException;

final class CatalogRuleViolation extends DomainException
{
    public static function cannotDeleteLastVariant(): self
    {
        return new self('Ürünün son aktif varyantı silinemez.');
    }

    public static function categoryHasChildren(): self
    {
        return new self('Alt kategorisi olan kategori silinemez.');
    }

    public static function categoryHasProducts(): self
    {
        return new self('İçinde ürün olan kategori silinemez. Önce ürünleri başka kategoriye taşıyın.');
    }

    public static function circularCategoryMove(): self
    {
        return new self('Kategori kendi alt kategorisinin altına taşınamaz.');
    }

    public static function tooManyCombinations(int $count, int $max): self
    {
        return new self("{$count} kombinasyon oluşur; en fazla {$max} izinli.");
    }

    public static function attributeNotVariantOption(string $code): self
    {
        return new self("\"{$code}\" özelliği varyant ekseni olarak kullanılamaz.");
    }

    public static function invalidVatRate(int $rate): self
    {
        return new self("%{$rate} KDV oranı ayarlarda tanımlı değil.");
    }

    public static function invalidSalePrice(): self
    {
        return new self('İndirimli fiyat liste fiyatından düşük olmalı.');
    }

    public static function cannotPublish(string $reason): self
    {
        return new self("Ürün yayınlanamaz: {$reason}");
    }
}
