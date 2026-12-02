<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Engine;

use App\Domain\Promotion\Enums\ActionType;

/**
 * Kampanya motoru — SAF ve deterministik: veritabanı, zaman, önbellek kullanmaz; yalnızca tamsayı kuruş.
 *
 * Birleşebilirlik (K-053): uygun kurallar (öncelik, id) sırasıyla değerlendirilir. "Birleşebilir" kurallar
 * art arda, her biri önceki indirimlerden KALAN tutar üzerinden uygulanır. "Tek başına" kuralların her biri
 * ayrıca tek başına hesaplanır; müşteri lehine en yüksek toplamı veren seçenek kazanır (eşitlikte birleşik yığın).
 */
final class PromotionEngine
{
    public const string MIN_SUBTOTAL = 'min_subtotal';

    public const string MIN_QUANTITY = 'min_quantity';

    public const string NO_ITEMS = 'no_items';

    public const string FIRST_ORDER = 'first_order';

    public const string NOT_COMBINABLE = 'not_combinable';

    public const string NO_DISCOUNT = 'no_discount';

    /** @param list<Rule> $rules */
    public function run(PromoContext $context, array $rules): PromoResult
    {
        usort($rules, fn (Rule $a, Rule $b): int => [$a->priority, $a->id] <=> [$b->priority, $b->id]);

        $eligible = [];
        $rejected = [];
        foreach ($rules as $rule) {
            $reason = $this->ineligibility($context, $rule);
            $reason === null ? $eligible[] = $rule : $rejected[] = ['rule' => $rule, 'reason' => $reason];
        }

        // Seçenek 1: birleşebilir kuralların yığını. Seçenek 2..n: her "tek başına" kural yalnız.
        $options = [$this->applySequence($context, array_values(array_filter($eligible, fn (Rule $r): bool => ! $r->exclusive)))];
        foreach ($eligible as $rule) {
            if ($rule->exclusive) {
                $options[] = $this->applySequence($context, [$rule]);
            }
        }

        $best = $options[0];
        foreach ($options as $option) {
            if ($option['total'] > $best['total']) {
                $best = $option;
            }
        }

        $appliedIds = array_map(fn (array $a): int => $a['rule']->id, $best['applied']);
        foreach ($eligible as $rule) {
            if (! in_array($rule->id, $appliedIds, true)) {
                $zero = $this->applySequence($context, [$rule])['total'] === 0 && $rule->action !== ActionType::FreeShipping;
                $rejected[] = ['rule' => $rule, 'reason' => $zero ? self::NO_DISCOUNT : self::NOT_COMBINABLE];
            }
        }

        return new PromoResult(array_filter($best['lines']), $best['shipping'], $best['applied'], $rejected);
    }

    private function ineligibility(PromoContext $context, Rule $rule): ?string
    {
        if ($rule->firstOrderOnly && $context->isFirstOrder === false) {
            return self::FIRST_ORDER;
        }

        if ($rule->minSubtotal !== null && $context->subtotal() < $rule->minSubtotal) {
            return self::MIN_SUBTOTAL;
        }

        $covered = array_filter($context->lines, $rule->covers(...));
        if ($covered === [] && $rule->action !== ActionType::FreeShipping) {
            return self::NO_ITEMS;
        }

        if ($rule->action === ActionType::TieredPercentage && $rule->tierFor($this->coveredSubtotal($covered)) === null) {
            return self::MIN_SUBTOTAL;
        }

        $qty = array_sum(array_map(fn (PromoLine $l): int => $l->quantity, $covered));
        if ($rule->minQuantity !== null && $qty < $rule->minQuantity) {
            return self::MIN_QUANTITY;
        }

        return null;
    }

    /**
     * @param  list<Rule>  $rules
     * @return array{total: int, lines: array<int, int>, shipping: int, applied: list<array{rule: Rule, amount: int, lines: array<int, int>, shipping: int}>}
     */
    private function applySequence(PromoContext $context, array $rules): array
    {
        $remaining = [];
        foreach ($context->lines as $line) {
            $remaining[$line->key] = $line->total();
        }
        $shippingLeft = $context->shipping;
        $lineTotals = array_fill_keys(array_keys($remaining), 0);
        $shippingTotal = 0;
        $applied = [];

        foreach ($rules as $rule) {
            [$lines, $shipping] = $this->applyRule($context, $rule, $remaining, $shippingLeft);
            $amount = array_sum($lines) + $shipping;

            if ($amount === 0 && $rule->action !== ActionType::FreeShipping) {
                continue;
            }

            foreach ($lines as $key => $d) {
                $remaining[$key] -= $d;
                $lineTotals[$key] += $d;
            }
            $shippingLeft -= $shipping;
            $shippingTotal += $shipping;
            $applied[] = ['rule' => $rule, 'amount' => $amount, 'lines' => $lines, 'shipping' => $shipping];
        }

        return ['total' => array_sum($lineTotals) + $shippingTotal, 'lines' => $lineTotals, 'shipping' => $shippingTotal, 'applied' => $applied];
    }

    /**
     * @param  array<int, int>  $remaining
     * @return array{0: array<int, int>, 1: int}
     */
    private function applyRule(PromoContext $context, Rule $rule, array $remaining, int $shippingLeft): array
    {
        if ($rule->action === ActionType::FreeShipping) {
            return [[], $this->cap($shippingLeft, $rule)];
        }

        $weights = [];
        $units = [];
        foreach ($context->lines as $line) {
            if ($rule->covers($line) && $remaining[$line->key] > 0) {
                $weights[$line->key] = $remaining[$line->key];
                $unit = intdiv($remaining[$line->key], $line->quantity);
                for ($i = 0; $i < $line->quantity; $i++) {
                    $units[] = ['key' => $line->key, 'price' => $unit];
                }
            }
        }

        if ($weights === []) {
            return [[], 0];
        }

        $base = array_sum($weights);

        $perLine = match ($rule->action) {
            ActionType::PercentageOff => self::allocate($this->percent($base, $rule->config['percent'] ?? 0), $weights),
            ActionType::FixedAmountOff => self::allocate(min($base, max(0, $rule->config['amount'] ?? 0)), $weights),
            ActionType::BuyXPayY => $this->buyXPayY($units, (int) ($rule->config['buy'] ?? 0), (int) ($rule->config['pay'] ?? 0)),
            ActionType::NthItemDiscount => $this->nthItem($units, (int) ($rule->config['nth'] ?? 0), (int) ($rule->config['percent'] ?? 0)),
            ActionType::TieredPercentage => self::allocate($this->percent($base, $rule->tierFor($this->coveredSubtotal(array_filter($context->lines, $rule->covers(...))))['percent'] ?? 0), $weights),
        };

        $total = array_sum($perLine);
        $capped = $this->cap($total, $rule);
        if ($capped < $total) {
            $perLine = self::allocate($capped, array_filter($perLine));
        }

        return [array_filter($perLine), 0];
    }

    /**
     * Her `buy` birimlik grupta en ucuz (buy − pay) birim bedava; gruplar tüm uygun birimler üzerinden kurulur.
     *
     * @param  list<array{key: int, price: int}>  $units
     * @return array<int, int>
     */
    private function buyXPayY(array $units, int $buy, int $pay): array
    {
        if ($buy < 2 || $pay < 1 || $pay >= $buy) {
            return [];
        }

        $free = intdiv(count($units), $buy) * ($buy - $pay);

        return $this->discountCheapest($units, $free, 100);
    }

    /**
     * Her n. birim için bir birim indirimli; indirim en ucuz birimlere uygulanır (mağaza lehine yaygın uygulama — ACIK-KARARLAR).
     *
     * @param  list<array{key: int, price: int}>  $units
     * @return array<int, int>
     */
    private function nthItem(array $units, int $nth, int $percent): array
    {
        if ($nth < 2 || $percent < 1) {
            return [];
        }

        return $this->discountCheapest($units, intdiv(count($units), $nth), min(100, $percent));
    }

    /**
     * @param  list<array{key: int, price: int}>  $units
     * @return array<int, int>
     */
    private function discountCheapest(array $units, int $count, int $percent): array
    {
        usort($units, fn (array $a, array $b): int => [$a['price'], $a['key']] <=> [$b['price'], $b['key']]);
        $result = [];
        foreach (array_slice($units, 0, $count) as $unit) {
            $result[$unit['key']] = ($result[$unit['key']] ?? 0) + $this->percent($unit['price'], $percent);
        }

        return $result;
    }

    /**
     * Sepet ipucu: otomatik kademeli kampanyalarda bir sonraki kademeye kalan tutar (en yakını).
     *
     * @param  list<Rule>  $rules
     * @return array{missing: int, percent: int, label: string}|null
     */
    public function nextTier(PromoContext $context, array $rules): ?array
    {
        $best = null;
        foreach ($rules as $rule) {
            if ($rule->action !== ActionType::TieredPercentage || $rule->isCoupon()) {
                continue;
            }

            $amount = $this->coveredSubtotal(array_filter($context->lines, $rule->covers(...)));
            if ($amount === 0) {
                continue;
            }

            foreach ($rule->tiers() as $tier) {
                if ($tier['min'] > $amount) {
                    $candidate = ['missing' => $tier['min'] - $amount, 'percent' => $tier['percent'], 'label' => $rule->label];
                    if ($best === null || $candidate['missing'] < $best['missing']) {
                        $best = $candidate;
                    }
                    break;
                }
            }
        }

        return $best;
    }

    /** @param array<int, PromoLine> $lines */
    private function coveredSubtotal(array $lines): int
    {
        return array_sum(array_map(fn (PromoLine $l): int => $l->total(), $lines));
    }

    private function cap(int $amount, Rule $rule): int
    {
        return $rule->maxDiscount !== null ? min($amount, max(0, $rule->maxDiscount)) : $amount;
    }

    /** Yüzde (tam sayı), yarım yukarı yuvarlama. */
    private function percent(int $amount, int $percent): int
    {
        $percent = max(0, min(100, $percent));

        return intdiv($amount * $percent * 2 + 100, 200);
    }

    /**
     * Tutarı ağırlıklara oransal böler (en büyük kalan yöntemi). Kuruş kaybı yok; hiçbir pay ağırlığını aşmaz.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    public static function allocate(int $amount, array $weights): array
    {
        $weights = array_filter($weights, fn (int $w): bool => $w > 0);
        $sum = array_sum($weights);
        if ($amount <= 0 || $sum === 0) {
            return [];
        }
        $amount = min($amount, $sum);

        $shares = [];
        $fractions = [];
        foreach ($weights as $key => $w) {
            $shares[$key] = intdiv($amount * $w, $sum);
            $fractions[$key] = ($amount * $w) % $sum;
        }

        $left = $amount - array_sum($shares);
        arsort($fractions);
        foreach (array_keys($fractions) as $key) {
            if ($left === 0) {
                break;
            }
            if ($shares[$key] < $weights[$key]) {
                $shares[$key]++;
                $left--;
            }
        }

        return array_filter($shares);
    }
}
