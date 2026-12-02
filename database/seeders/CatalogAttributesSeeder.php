<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Badge;
use App\Domain\Catalog\Support\SlugGenerator;
use Illuminate\Database\Seeder;

/**
 * Tesbih özellikleri ve rozetler. Canlıda da çalıştırılabilir; idempotent (code ile).
 */
class CatalogAttributesSeeder extends Seeder
{
    public function run(): void
    {
        $attributes = [
            ['code' => 'material', 'name' => 'Malzeme', 'type' => AttributeType::Select, 'filter' => true,
                'values' => ['Sıkma Kehribar', 'Damla Kehribar', 'Fosil Kehribar', 'Oltu Taşı', 'Kuka', 'Sedef', 'Gümüş', 'Abanoz', 'Kuka & Gümüş İşlemeli']],
            ['code' => 'bead_count', 'name' => 'Boncuk sayısı', 'type' => AttributeType::Select, 'filter' => true, 'values' => ['33', '45', '66', '99']],
            ['code' => 'bead_size', 'name' => 'Boncuk ölçüsü', 'type' => AttributeType::Select, 'filter' => true, 'variant' => true,
                'values' => ['6 mm', '7 mm', '8 mm', '9 mm', '10 mm', '12 mm']],
            ['code' => 'bead_shape', 'name' => 'Boncuk şekli', 'type' => AttributeType::Select, 'filter' => true, 'values' => ['Küre', 'Arpa', 'Kesme', 'Fıçı', 'Silindir']],
            ['code' => 'color', 'name' => 'Renk', 'type' => AttributeType::Select, 'filter' => true,
                'values' => ['Bal' => '#c68e17', 'Konyak' => '#8b4513', 'Sarı' => '#e3b23c', 'Siyah' => '#1c1c1c', 'Beyaz' => '#f5f1e6', 'Yeşil' => '#3f6b3a']],
            ['code' => 'imame_type', 'name' => 'İmame tipi', 'type' => AttributeType::Select, 'values' => ['Aynı taş', 'Gümüş', 'Tuğralı gümüş', 'Kazaziye']],
            ['code' => 'tassel_type', 'name' => 'Püskül tipi', 'type' => AttributeType::Select, 'values' => ['Gümüş püskül', 'İpek püskül', 'Kazaziye püskül', 'Kamçı']],
            ['code' => 'tassel_color', 'name' => 'Püskül rengi', 'type' => AttributeType::Select, 'variant' => true,
                'values' => ['Siyah' => '#1c1c1c', 'Bordo' => '#6d1a24', 'Lacivert' => '#1f2a44', 'Yeşil' => '#2f5d3a', 'Gümüş' => '#c0c0c0']],
            ['code' => 'weight', 'name' => 'Ağırlık', 'type' => AttributeType::Number, 'unit' => 'gr'],
            ['code' => 'handmade', 'name' => 'El işçiliği', 'type' => AttributeType::Boolean, 'filter' => true],
            ['code' => 'origin', 'name' => 'Menşei', 'type' => AttributeType::Text],
            ['code' => 'certified', 'name' => 'Sertifikalı', 'type' => AttributeType::Boolean],
        ];

        foreach ($attributes as $position => $def) {
            $attribute = Attribute::query()->withTrashed()->updateOrCreate(['code' => $def['code']], [
                'name' => ['tr' => $def['name']],
                'type' => $def['type'],
                'unit' => $def['unit'] ?? null,
                'is_filterable' => $def['filter'] ?? false,
                'is_variant_option' => $def['variant'] ?? false,
                'position' => $position,
            ]);

            $i = 0;
            foreach ($def['values'] ?? [] as $key => $value) {
                [$label, $swatch] = is_string($key) ? [$key, $value] : [$value, null];
                AttributeValue::query()->updateOrCreate(
                    ['attribute_id' => $attribute->id, 'slug' => SlugGenerator::slugify($label)],
                    ['value' => ['tr' => $label], 'swatch' => $swatch, 'position' => $i++],
                );
            }
        }

        foreach ([
            ['new', 'Yeni', '#2563eb'], ['handmade', 'El Yapımı', '#7a4b2a'], ['limited', 'Sınırlı Sayıda', '#b45309'],
            ['bestseller', 'Çok Satan', '#15803d'], ['certified', 'Sertifikalı', '#6d28d9'],
        ] as $position => [$code, $name, $color]) {
            Badge::query()->updateOrCreate(['code' => $code], ['name' => ['tr' => $name], 'color' => $color, 'position' => $position]);
        }
    }
}
