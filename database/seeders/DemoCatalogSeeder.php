<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Actions\GenerateVariantsAction;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\SaveProductAction;
use App\Domain\Catalog\Actions\SyncProductAttributesAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Badge;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Support\SlugGenerator;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Yalnızca yerel/demo: tesbih kategorileri ve örnek ürünler. Ürünler Action'larla oluşturulur
 * (stok hareketleri ve fiyat geçmişi gerçek akışla yazılır).
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo katalog canlı ortamda yüklenemez.');
        }

        if (Product::query()->withTrashed()->exists()) {
            $this->command?->warn('Katalogda ürün var; demo veri atlandı.');

            return;
        }

        $this->call(CatalogAttributesSeeder::class);

        $cats = resolve(CategoryActions::class);
        $tesbih = $cats->save(['name' => 'Tesbihler']);
        $kehribar = $cats->save(['name' => 'Kehribar Tesbihler', 'parent_id' => $tesbih->id]);
        $damla = $cats->save(['name' => 'Damla Kehribar', 'parent_id' => $kehribar->id]);
        $sikma = $cats->save(['name' => 'Sıkma Kehribar', 'parent_id' => $kehribar->id]);
        $cats->save(['name' => 'Fosil Kehribar', 'parent_id' => $kehribar->id]);
        $oltu = $cats->save(['name' => 'Oltu Taşı Tesbihler', 'parent_id' => $tesbih->id]);
        $kuka = $cats->save(['name' => 'Kuka Tesbihler', 'parent_id' => $tesbih->id]);
        $cats->save(['name' => 'Sedef Tesbihler', 'parent_id' => $tesbih->id]);
        $cats->save(['name' => 'Gümüş Tesbihler', 'parent_id' => $tesbih->id]);
        $aks = $cats->save(['name' => 'Aksesuarlar']);
        $cats->save(['name' => 'Püskül', 'parent_id' => $aks->id]);
        $cats->save(['name' => 'Tesbih Kutusu', 'parent_id' => $aks->id]);

        $brand = Brand::query()->create(['name' => 'Erzurum Oltu Atölyesi', 'slug' => 'erzurum-oltu-atolyesi']);
        $usta = Brand::query()->create(['name' => 'Kehribar Ustası', 'slug' => 'kehribar-ustasi']);

        $v = fn (string $code, string $label): ?int => AttributeValue::query()
            ->whereRelation('attribute', 'code', $code)->where('slug', SlugGenerator::slugify($label))->value('id');
        $a = fn (string $code): int => (int) Attribute::query()->where('code', $code)->value('id');
        $badge = fn (string $code): int => (int) Badge::query()->where('code', $code)->value('id');

        $save = resolve(SaveProductAction::class);
        $attrs = resolve(SyncProductAttributesAction::class);
        $publish = resolve(PublishProductAction::class);

        // 1) Varyantlı: boncuk ölçüsü × püskül rengi
        $p1 = $save->handle([
            'name' => 'Sıkma Kehribar Tesbih 33\'lük',
            'short_description' => 'Baltık kehribarından sıkma tekniğiyle, el işçiliği tesbih.',
            'description' => '<p>Baltık kehribarı tozlarının ısı ve basınçla birleştirilmesiyle elde edilen <strong>sıkma kehribar</strong>. Hafif, sıcak tutuşlu ve dayanıklıdır.</p><ul><li>33 boncuk</li><li>Aynı taş imame</li></ul>',
            'brand_id' => $usta->id, 'primary_category_id' => $sikma->id, 'categories' => [$sikma->id], 'vat_rate' => 20, 'is_featured' => true,
        ]);
        $attrs->handle($p1, [$a('material') => $v('material', 'Sıkma Kehribar'), $a('bead_count') => $v('bead_count', '33'), $a('bead_shape') => $v('bead_shape', 'Küre'), $a('color') => $v('color', 'Bal'), $a('imame_type') => $v('imame_type', 'Aynı taş'), $a('handmade') => true]);
        resolve(GenerateVariantsAction::class)->handle($p1, [
            $a('bead_size') => [$v('bead_size', '8 mm'), $v('bead_size', '10 mm')],
            $a('tassel_color') => [$v('tassel_color', 'Siyah'), $v('tassel_color', 'Bordo')],
        ], Money::parse('1.450,00'), 4);
        // 10 mm daha pahalı
        foreach ($p1->variants()->whereHas('optionValues', fn ($q) => $q->where('attribute_values.id', $v('bead_size', '10 mm')))->get() as $variant) {
            resolve(UpdateVariantPricingAction::class)->handle($variant, Money::parse('1.850,00'));
        }
        $publish->handle($p1);

        // 2) Tek parça, sınırlı
        $p2 = $save->handle([
            'name' => 'Damla Kehribar 33\'lük Kazaziye Püsküllü',
            'short_description' => 'Tek parça doğal damla kehribar, kazaziye püskül ve imame.',
            'description' => '<p>Doğal <strong>damla kehribar</strong> boncuklar, el örgüsü gümüş kazaziye püskül ile. Tek üretim.</p>',
            'brand_id' => $usta->id, 'primary_category_id' => $damla->id, 'categories' => [$damla->id], 'vat_rate' => 20, 'is_featured' => true,
            'default_variant' => ['sku' => 'TSB-DMK-33-KZY', 'price' => Money::parse('12.500,00'), 'stock' => 1, 'weight_grams' => 38],
        ]);
        $attrs->handle($p2, [$a('material') => $v('material', 'Damla Kehribar'), $a('bead_count') => $v('bead_count', '33'), $a('tassel_type') => $v('tassel_type', 'Kazaziye püskül'), $a('imame_type') => $v('imame_type', 'Kazaziye'), $a('weight') => '38', $a('handmade') => true, $a('certified') => true]);
        $p2->badges()->sync([$badge('limited'), $badge('handmade'), $badge('certified')]);
        $publish->handle($p2);

        // 3) Ön sipariş
        $p3 = $save->handle([
            'name' => 'Oltu Taşı 99\'luk Gümüş İmameli',
            'short_description' => 'Erzurum oltu taşı, 925 ayar gümüş imame.',
            'description' => '<p>Erzurum\'dan <strong>oltu taşı</strong>, 99 boncuk, gümüş imame ve püskül.</p>',
            'brand_id' => $brand->id, 'primary_category_id' => $oltu->id, 'categories' => [$oltu->id], 'vat_rate' => 20,
            'default_variant' => ['sku' => 'TSB-OLT-99-GMS', 'price' => Money::parse('3.200,00'), 'sale_price' => Money::parse('2.890,00'), 'stock' => 0, 'allow_backorder' => true, 'backorder_available_at' => now()->addWeeks(2)->toDateString()],
        ]);
        $attrs->handle($p3, [$a('material') => $v('material', 'Oltu Taşı'), $a('bead_count') => $v('bead_count', '99'), $a('imame_type') => $v('imame_type', 'Gümüş'), $a('tassel_type') => $v('tassel_type', 'Gümüş püskül'), $a('origin') => 'Erzurum']);
        $publish->handle($p3);

        // 4) Kuka — düşük stok
        $p4 = $save->handle([
            'name' => 'Kuka Tesbih 33\'lük Gümüş İşlemeli',
            'short_description' => 'Gümüş tel işlemeli kuka boncuklar.',
            'primary_category_id' => $kuka->id, 'categories' => [$kuka->id], 'vat_rate' => 20,
            'default_variant' => ['price' => Money::parse('2.100,00'), 'stock' => 2],
        ]);
        $attrs->handle($p4, [$a('material') => $v('material', 'Kuka & Gümüş İşlemeli'), $a('bead_count') => $v('bead_count', '33'), $a('handmade') => true]);
        $publish->handle($p4);

        // 5) Taslak
        $save->handle([
            'name' => 'Fosil Kehribar 45\'lik (hazırlanıyor)',
            'categories' => [$kehribar->id], 'vat_rate' => 20,
            'default_variant' => ['price' => Money::parse('6.750,00'), 'stock' => 3],
        ]);
    }
}
