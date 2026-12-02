<?php

declare(strict_types=1);

namespace App\Domain\Legal\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Sürümlü yasal metin türleri. Sipariş şablonları ({{yer.tutucu}} içerir) sipariş anında doldurulup siparişe kopyalanır;
 * diğerleri mağazada /yasal/{adres} altında yayımlanır.
 */
enum LegalDocumentType: string implements HasLabel
{
    case PreliminaryInformation = 'preliminary_information';
    case DistanceSales = 'distance_sales';
    case PrivacyNotice = 'privacy_notice';
    case CookiePolicy = 'cookie_policy';
    case ReturnPolicy = 'return_policy';
    case TermsOfUse = 'terms_of_use';
    case CommercialMessageConsent = 'commercial_message_consent';

    public function getLabel(): string
    {
        return match ($this) {
            self::PreliminaryInformation => 'Ön bilgilendirme formu (sipariş şablonu)',
            self::DistanceSales => 'Mesafeli satış sözleşmesi (sipariş şablonu)',
            self::PrivacyNotice => 'KVKK aydınlatma metni',
            self::CookiePolicy => 'Çerez politikası',
            self::ReturnPolicy => 'İptal ve iade koşulları',
            self::TermsOfUse => 'Kullanım koşulları',
            self::CommercialMessageConsent => 'Ticari elektronik ileti onay metni',
        };
    }

    public function isOrderTemplate(): bool
    {
        return $this === self::PreliminaryInformation || $this === self::DistanceSales;
    }

    /** Mağazadaki adres parçası (sipariş şablonlarında yok). */
    public function slug(): ?string
    {
        return match ($this) {
            self::PrivacyNotice => 'kvkk-aydinlatma-metni',
            self::CookiePolicy => 'cerez-politikasi',
            self::ReturnPolicy => 'iptal-ve-iade-kosullari',
            self::TermsOfUse => 'kullanim-kosullari',
            self::CommercialMessageConsent => 'ticari-ileti-onay-metni',
            default => null,
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->slug() === $slug) {
                return $case;
            }
        }

        return null;
    }
}
