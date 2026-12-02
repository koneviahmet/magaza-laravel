<?php

declare(strict_types=1);

namespace App\Domain\Shared\Concerns;

use Spatie\Translatable\HasTranslations;

/**
 * Çevrilebilir alanlar dışarıya (form doldurma, toArray/JSON) aktif dilde metin olarak verilir;
 * eksik çeviri varsayılan dile düşer. Tüm diller için getTranslations() kullanılır.
 */
trait HasLocalizedTranslations
{
    use HasTranslations;

    /** @return array<string, mixed> */
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();

        foreach ($this->getTranslatableAttributes() as $key) {
            if (array_key_exists($key, $attributes)) {
                $value = $this->getTranslation($key, app()->getLocale());
                $attributes[$key] = $value === '' ? null : $value;
            }
        }

        return $attributes;
    }
}
