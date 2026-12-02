<?php

declare(strict_types=1);

namespace App\Domain\Shared\ValueObjects;

use App\Domain\Shared\Enums\Currency;
use App\Domain\Shared\Exceptions\CurrencyMismatchException;
use InvalidArgumentException;
use JsonSerializable;
use NumberFormatter;
use Stringable;

/**
 * Para tutarı. Değişmez (immutable) değer nesnesi.
 *
 * Tutar her zaman alt birim (kuruş) cinsinden integer olarak tutulur;
 * float ile hesaplama yapılmaz. Yuvarlama: yarım yukarı (half-up).
 */
final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(
        public int $amount,
        public Currency $currency,
    ) {}

    /** Kuruş cinsinden tutardan oluşturur: Money::of(12990) = 129,90 ₺ */
    public static function of(int $amount, Currency|string $currency = Currency::TRY): self
    {
        return new self($amount, self::currency($currency));
    }

    public static function zero(Currency|string $currency = Currency::TRY): self
    {
        return new self(0, self::currency($currency));
    }

    /**
     * Ondalıklı metinden oluşturur: Money::parse('129.90') veya Money::parse('1.299,90').
     * Float kullanılmaz; metin basamak basamak çözümlenir.
     */
    public static function parse(string|int $value, Currency|string $currency = Currency::TRY): self
    {
        $currency = self::currency($currency);

        if (is_int($value)) {
            return new self($value * $currency->subunit(), $currency);
        }

        $value = str_replace([' ', '₺', '$', '€', '£'], '', trim($value));

        // Türkçe biçim (1.299,90) → 1299.90
        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        if (! preg_match('/^(-)?(\d+)(?:\.(\d+))?$/', $value, $m)) {
            throw new InvalidArgumentException("Geçersiz tutar: {$value}");
        }

        $decimals = $currency->decimals();
        $fraction = $m[3] ?? '';
        $kept = str_pad(substr($fraction, 0, $decimals), $decimals, '0');
        $minor = (int) $m[2] * $currency->subunit() + (int) $kept;

        // Fazla basamak varsa yarım yukarı yuvarla.
        if (strlen($fraction) > $decimals && (int) substr($fraction, $decimals, 1) >= 5) {
            $minor++;
        }

        return new self($m[1] === '-' ? -$minor : $minor, $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount - $other->amount, $this->currency);
    }

    /** Adetle çarpma (sepet satırı): 3 × 129,90 */
    public function multiply(int $quantity): self
    {
        return new self($this->amount * $quantity, $this->currency);
    }

    /**
     * Yüzde hesabı (indirim, KDV): percentage(20) → tutarın %20'si.
     * Oran metin olarak da verilebilir ('12.5'). Sonuç yarım yukarı yuvarlanır.
     */
    public function percentage(int|string $percent): self
    {
        // Oranı 1/10000 hassasiyetle tamsayıya çevir: 12.5 → 125000
        $percent = (string) $percent;
        if (! is_numeric($percent)) {
            throw new InvalidArgumentException("Geçersiz oran: {$percent}");
        }
        $scaled = (int) bcmul($percent, '10000', 0);
        $product = $this->amount * $scaled; // tutar × oran × 10000
        $divisor = 100 * 10000;

        return new self($this->roundDiv($product, $divisor), $this->currency);
    }

    /**
     * Kesirle çarpma: multiplyRatio(20, 120) → tutar × 20/120, yarım yukarı yuvarlanır.
     * KDV dahil fiyattan KDV ayırmak gibi kesin oran hesapları için.
     */
    public function multiplyRatio(int $numerator, int $denominator): self
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Payda sıfır olamaz.');
        }

        return new self($this->roundDiv($this->amount * $numerator, $denominator), $this->currency);
    }

    /**
     * Tutarı parçalara oransal böler; kuruş kaybı olmaz.
     * allocate(1, 1, 1) → 100,00 ₺ = 33,34 + 33,33 + 33,33
     *
     * @return list<self>
     */
    public function allocate(int ...$ratios): array
    {
        $total = array_sum($ratios);

        if ($total <= 0) {
            throw new InvalidArgumentException('Oranların toplamı sıfırdan büyük olmalı.');
        }

        $remainder = $this->amount;
        $results = [];

        foreach ($ratios as $ratio) {
            $share = intdiv($this->amount * $ratio, $total);
            $results[] = $share;
            $remainder -= $share;
        }

        for ($i = 0; $remainder > 0; $i++, $remainder--) {
            $results[$i]++;
        }

        return array_values(array_map(fn (int $a): self => new self($a, $this->currency), $results));
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount === $other->amount;
    }

    public function greaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->amount > $other->amount;
    }

    public function lessThan(self $other): bool
    {
        $this->assertSameCurrency($other);

        return $this->amount < $other->amount;
    }

    /** Ondalıklı metin: "1299.90" (API, ödeme sağlayıcıları için). */
    public function toDecimal(): string
    {
        $decimals = $this->currency->decimals();
        $abs = abs($this->amount);
        $major = intdiv($abs, $this->currency->subunit());
        $minor = str_pad((string) ($abs % $this->currency->subunit()), $decimals, '0', STR_PAD_LEFT);

        return ($this->amount < 0 ? '-' : '').$major.'.'.$minor;
    }

    /** Yerel biçim: tr → "₺1.299,90" */
    public function format(?string $locale = null): string
    {
        $formatter = new NumberFormatter($locale ?? app()->getLocale(), NumberFormatter::CURRENCY);

        return (string) $formatter->formatCurrency((float) $this->toDecimal(), $this->currency->value);
    }

    /** @return array{amount: int, currency: string, formatted: string} */
    public function jsonSerialize(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency->value,
            'formatted' => $this->format(),
        ];
    }

    public function __toString(): string
    {
        return $this->format();
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw CurrencyMismatchException::between($this->currency, $other->currency);
        }
    }

    private static function currency(Currency|string $currency): Currency
    {
        return $currency instanceof Currency ? $currency : Currency::from(strtoupper($currency));
    }

    /** Tamsayı bölme, yarım yukarı (sıfırdan uzağa) yuvarlama. */
    private function roundDiv(int $numerator, int $divisor): int
    {
        $quotient = intdiv($numerator, $divisor);
        $remainder = $numerator % $divisor;

        if (abs($remainder) * 2 >= $divisor) {
            $quotient += $numerator < 0 ? -1 : 1;
        }

        return $quotient;
    }
}
