<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Actions;

use App\Domain\Catalog\Support\SlugGenerator;
use App\Domain\Promotion\Engine\Rule;
use App\Domain\Promotion\Enums\ActionType;
use App\Domain\Promotion\Models\Promotion;
use Illuminate\Validation\ValidationException;

/** Kampanya oluştur/güncelle. `action_config` tipe göre doğrulanır; tutarlar kuruş (int). */
final class SavePromotionAction
{
    /** @param array<string, mixed> $data */
    public function handle(?Promotion $promotion, array $data): Promotion
    {
        $action = $data['action_type'] instanceof ActionType ? $data['action_type'] : ActionType::from((string) $data['action_type']);
        $data['action_config'] = $this->config($action, (array) ($data['action_config'] ?? []));

        if (filled($data['starts_at'] ?? null) && filled($data['ends_at'] ?? null) && strtotime((string) $data['ends_at']) <= strtotime((string) $data['starts_at'])) {
            throw ValidationException::withMessages(['data.ends_at' => 'Bitiş, başlangıçtan sonra olmalı.']);
        }

        foreach (['product_ids', 'category_ids', 'brand_ids'] as $key) {
            $data[$key] = array_values(array_map(intval(...), array_filter((array) ($data[$key] ?? [])))) ?: null;
        }

        $data['is_public'] = (bool) ($data['is_public'] ?? false);
        $slug = trim((string) ($data['slug'] ?? ''));
        if ($slug !== '' && SlugGenerator::slugify($slug) !== $slug) {
            throw ValidationException::withMessages(['data.slug' => 'Adres yalnızca küçük harf, rakam ve tire içerebilir.']);
        }
        $data['slug'] = $slug !== '' || $data['is_public']
            ? SlugGenerator::unique($slug !== '' ? $slug : (string) ($data['label'] ?? $promotion?->label), Promotion::class, $promotion?->id)
            : null;

        $promotion ??= new Promotion;
        $promotion->fill($data)->save();

        return $promotion;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, int>
     */
    private function config(ActionType $action, array $config): array
    {
        $int = fn (string $k): int => (int) ($config[$k] ?? 0);
        $fail = fn (string $k, string $m): never => throw ValidationException::withMessages(["data.action_config.{$k}" => $m]);

        return match ($action) {
            ActionType::PercentageOff => ($p = $int('percent')) >= 1 && $p <= 100 ? ['percent' => $p] : $fail('percent', 'Yüzde 1 ile 100 arasında olmalı.'),
            ActionType::FixedAmountOff => ($a = $int('amount')) > 0 ? ['amount' => $a] : $fail('amount', 'Tutar sıfırdan büyük olmalı.'),
            ActionType::BuyXPayY => ($b = $int('buy')) >= 2 && ($y = $int('pay')) >= 1 && $y < $b ? ['buy' => $b, 'pay' => $y] : $fail('pay', '"Öde" adedi 1 ile "Al" adedinin bir eksiği arasında olmalı.'),
            ActionType::NthItemDiscount => ($n = $int('nth')) >= 2 && ($p = $int('percent')) >= 1 && $p <= 100 ? ['nth' => $n, 'percent' => $p] : $fail('nth', 'N en az 2, yüzde 1–100 olmalı.'),
            ActionType::FreeShipping => [],
            ActionType::TieredPercentage => $this->tiers($config, $fail),
        };
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  callable(string, string): never  $fail
     * @return array<string, int>
     */
    private function tiers(array $config, callable $fail): array
    {
        $out = [];
        $lastMin = 0;
        $lastPercent = 0;

        for ($i = 1; $i <= Rule::MAX_TIERS; $i++) {
            $min = (int) ($config["tier{$i}_min"] ?? 0);
            $percent = (int) ($config["tier{$i}_percent"] ?? 0);
            if ($min === 0 && $percent === 0) {
                continue;
            }
            if ($min <= $lastMin) {
                $fail("tier{$i}_min", 'Kademe tutarları sırayla artmalı ve sıfırdan büyük olmalı.');
            }
            if ($percent < 1 || $percent > 100 || $percent <= $lastPercent) {
                $fail("tier{$i}_percent", 'Yüzde 1–100 arasında olmalı ve önceki kademeden büyük olmalı.');
            }
            $out["tier{$i}_min"] = $min;
            $out["tier{$i}_percent"] = $percent;
            [$lastMin, $lastPercent] = [$min, $percent];
        }

        return $out !== [] ? $out : $fail('tier1_min', 'En az bir kademe girin.');
    }
}
