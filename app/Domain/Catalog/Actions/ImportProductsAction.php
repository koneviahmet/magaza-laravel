<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Support\SlugGenerator;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SplFileObject;
use Throwable;

/**
 * CSV'den toplu ürün ekleme/güncelleme (docs/LAUNCH.md → "Ürünleri yükleme").
 *
 * - Kimlik SKU'dur: SKU varsa günceller, yoksa tek varyantlı yeni ürün açar.
 * - SKU varyantlı bir ürünün varyantıysa yalnızca o varyantın fiyatı/stoğu güncellenir.
 * - Boş hücre = mevcut değeri koru. İndirimi kaldırmak için sale_price "-" yazılır.
 * - Her satır kendi işleminde yazılır; hatalı satır atlanır, diğerleri devam eder.
 * - Deneme kipinde tüm satırlar gerçek akıştan geçer, sonra geri alınır (görseller kopyalanmaz).
 */
final class ImportProductsAction
{
    public const array COLUMNS = ['sku', 'name', 'category', 'extra_categories', 'brand', 'price', 'sale_price', 'stock', 'vat_rate', 'weight_grams', 'barcode', 'short_description', 'description', 'meta_title', 'meta_description', 'is_featured', 'images', 'publish'];

    private const array IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const int MAX_ROWS = 5000;

    /** @var array<string, Attribute|null> */
    private array $attributeCache = [];

    public function __construct(
        private readonly SaveProductAction $save,
        private readonly SyncProductAttributesAction $attributes,
        private readonly PublishProductAction $publish,
        private readonly UpdateVariantPricingAction $pricing,
        private readonly RecordStockMovementAction $stock,
    ) {}

    /**
     * @return array{created: int, updated: int, failed: int, published: int, errors: list<array{line: int, sku: string, message: string}>, warnings: list<array{line: int, sku: string, message: string}>}
     */
    public function handle(string $csvPath, bool $dryRun = false, ?string $imageDir = null, bool $publishAll = false, ?User $user = null): array
    {
        $report = ['created' => 0, 'updated' => 0, 'failed' => 0, 'published' => 0, 'errors' => [], 'warnings' => []];
        $imageRoot = $imageDir !== null ? realpath($imageDir) : null;

        if ($imageDir !== null && ($imageRoot === false || ! is_dir($imageRoot))) {
            throw new InvalidArgumentException("Görsel klasörü bulunamadı: {$imageDir}");
        }

        $rows = $this->readCsv($csvPath);
        $seen = [];

        $run = function () use ($rows, $dryRun, $imageRoot, $publishAll, $user, &$report, &$seen): void {
            foreach ($rows as $line => $row) {
                $sku = Str::upper(trim($row['sku'] ?? ''));

                try {
                    if (isset($seen[$sku])) {
                        throw new InvalidArgumentException("SKU dosyada tekrar ediyor (satır {$seen[$sku]}).");
                    }
                    $seen[$sku] = $line;

                    $result = DB::transaction(fn (): array => $this->importRow($row, $sku, $dryRun ? null : ($imageRoot ?: null), $imageRoot !== null, $user));
                    $report[$result['created'] ? 'created' : 'updated']++;

                    if ($publishAll || $this->truthy($row['publish'] ?? '')) {
                        try {
                            $this->publish->handle($result['product']);
                            $report['published']++;
                        } catch (DomainException $e) {
                            $report['warnings'][] = ['line' => $line, 'sku' => $sku, 'message' => 'Taslak kaldı: '.$e->getMessage()];
                        }
                    }

                    foreach ($result['warnings'] as $warning) {
                        $report['warnings'][] = ['line' => $line, 'sku' => $sku, 'message' => $warning];
                    }
                } catch (Throwable $e) {
                    $report['failed']++;
                    $report['errors'][] = ['line' => $line, 'sku' => $sku, 'message' => $e instanceof DomainException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'Beklenmeyen hata: '.class_basename($e)];

                    if (! $e instanceof DomainException && ! $e instanceof InvalidArgumentException) {
                        report($e);
                    }
                }
            }
        };

        if (! $dryRun) {
            $run();

            return $report;
        }

        DB::beginTransaction();
        try {
            $run();
        } finally {
            DB::rollBack();
        }

        return $report;
    }

    /**
     * @param  array<string, string>  $row
     * @return array{product: Product, created: bool, warnings: list<string>}
     */
    private function importRow(array $row, string $sku, ?string $copyImagesFrom, bool $checkImages, ?User $user): array
    {
        if (! preg_match('/^[A-Z0-9][A-Z0-9._-]{0,63}$/', $sku)) {
            throw new InvalidArgumentException('SKU boş veya geçersiz (harf, rakam, . _ - ; en fazla 64 karakter).');
        }

        $warnings = [];
        $variant = ProductVariant::query()->where('sku', $sku)->with('product')->first();

        // Varyantlı ürünün bir varyantı: yalnızca fiyat ve stok.
        if ($variant instanceof ProductVariant && $variant->product->has_variants) {
            $this->updateVariantPricing($variant, $row, $user);
            $this->updateStock($variant, $row, $user);

            return ['product' => $variant->product, 'created' => false, 'warnings' => ['Varyantlı ürün: yalnızca fiyat/stok güncellendi.']];
        }

        $product = $variant?->product;
        $created = ! $product instanceof Product;
        $data = $created ? [] : $this->currentData($product);

        $name = $this->cell($row, 'name');
        if ($created && $name === null) {
            throw new InvalidArgumentException('Yeni ürün için name zorunlu.');
        }
        if ($name !== null) {
            $data['name'] = mb_substr($name, 0, 255);
        }

        foreach (['short_description' => 500, 'description' => 20000, 'meta_title' => 255, 'meta_description' => 500] as $field => $max) {
            if (($value = $this->cell($row, $field)) !== null) {
                $data[$field] = mb_substr($value, 0, $max);
            }
        }

        if (($category = $this->cell($row, 'category')) !== null) {
            $primary = $this->findCategory($category);
            $data['primary_category_id'] = $primary->id;
            $data['categories'] = array_values(array_unique([$primary->id, ...array_map(
                fn (string $c): int => $this->findCategory($c)->id,
                $this->list($this->cell($row, 'extra_categories')),
            )]));
        } elseif ($created) {
            throw new InvalidArgumentException('Yeni ürün için category zorunlu.');
        }

        if (($brand = $this->cell($row, 'brand')) !== null) {
            $data['brand_id'] = $this->findOrCreateBrand($brand)->id;
        }
        if (($vat = $this->cell($row, 'vat_rate')) !== null) {
            $data['vat_rate'] = $this->integer($vat, 'vat_rate');
        }
        if (($featured = $this->cell($row, 'is_featured')) !== null) {
            $data['is_featured'] = $this->truthy($featured);
        }

        $price = $this->money($row, 'price');
        if ($created && ! $price instanceof Money) {
            throw new InvalidArgumentException('Yeni ürün için price zorunlu.');
        }

        $default = $created ? [] : $this->currentVariantData($variant);
        $default['sku'] = $sku;
        if ($price instanceof Money) {
            $default['price'] = $price;
        }
        $sale = $this->cell($row, 'sale_price');
        if ($sale === '-') {
            $default['sale_price'] = null;
        } elseif ($sale !== null) {
            $default['sale_price'] = $this->money($row, 'sale_price');
        }
        if (($weight = $this->cell($row, 'weight_grams')) !== null) {
            $default['weight_grams'] = $this->integer($weight, 'weight_grams');
        }
        if (($barcode = $this->cell($row, 'barcode')) !== null) {
            $default['barcode'] = mb_substr($barcode, 0, 64);
        }
        if ($created) {
            $default['stock'] = $this->integer($this->cell($row, 'stock') ?? '0', 'stock');
        }
        $data['default_variant'] = $default;

        $product = $this->save->handle($data, $product, $user);

        if ($variant instanceof ProductVariant) { // yalnızca güncellemede dolu
            $this->updateStock($variant->refresh(), $row, $user);
        }

        $values = $this->attributeValues($row);
        if ($values !== []) {
            $this->attributes->handle($product, $values);
        }

        $images = $checkImages ? $this->resolveImages($row, $sku, $copyImagesFrom ?? '') : [];
        if ($images !== [] && $copyImagesFrom !== null) {
            if ($product->getMedia('gallery')->isEmpty()) {
                foreach ($images as $path) {
                    $product->addMedia($path)->preservingOriginal()->toMediaCollection('gallery');
                }
            } else {
                $warnings[] = 'Ürünün görselleri var; yeni görseller eklenmedi.';
            }
        }

        return ['product' => $product, 'created' => $created, 'warnings' => $warnings];
    }

    /** @return array<int, array<string, string>> satır no (başlık = 1) => kolon => değer */
    private function readCsv(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("CSV okunamadı: {$path}");
        }

        $file = new SplFileObject($path);
        $first = $file->fgets();
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $file->rewind();
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $file->setCsvControl($delimiter, '"', '');

        $header = null;
        $rows = [];

        foreach ($file as $index => $cells) {
            if (! is_array($cells) || $cells === [null]) {
                continue;
            }
            // Dışa aktarmanın formül koruması ('=…) geri alınır.
            $cells = array_map(fn ($c): string => (string) preg_replace("/^'(?=[=+\\-@\t\r])/", '', trim((string) $c)), $cells);

            if ($header === null) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0]) ?? $cells[0];
                $header = array_map(Str::lower(...), $cells);
                $unknown = array_filter($header, fn (string $h): bool => ! in_array($h, self::COLUMNS, true) && ! str_starts_with($h, 'attr:'));
                if ($unknown !== []) {
                    throw new InvalidArgumentException('Bilinmeyen kolon(lar): '.implode(', ', $unknown));
                }
                if (! in_array('sku', $header, true)) {
                    throw new InvalidArgumentException('sku kolonu zorunlu.');
                }

                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new InvalidArgumentException('Bir dosyada en fazla '.self::MAX_ROWS.' satır olabilir; dosyayı bölün.');
            }

            $rows[$index + 1] = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
        }

        if ($header === null) {
            throw new InvalidArgumentException('CSV boş.');
        }

        return $rows;
    }

    /** @param array<string, string> $row */
    private function cell(array $row, string $key): ?string
    {
        $value = trim($row[$key] ?? '');

        return $value === '' ? null : $value;
    }

    /** @return list<string> */
    private function list(?string $value): array
    {
        return $value === null ? [] : array_values(array_filter(array_map(trim(...), explode('|', $value)), fn (string $v): bool => $v !== ''));
    }

    /** @param array<string, string> $row */
    private function money(array $row, string $key): ?Money
    {
        $value = $this->cell($row, $key);
        if ($value === null) {
            return null;
        }

        try {
            $money = Money::parse($value, store()->currency());
        } catch (Throwable) {
            throw new InvalidArgumentException("{$key} geçersiz tutar: {$value} (örn. 1.450,00)");
        }

        if ($money->isNegative() || ($key === 'price' && $money->isZero())) {
            throw new InvalidArgumentException("{$key} sıfırdan büyük olmalı.");
        }

        return $money;
    }

    private function integer(string $value, string $key): int
    {
        if (! preg_match('/^\d{1,9}$/', $value)) {
            throw new InvalidArgumentException("{$key} sıfır veya pozitif tam sayı olmalı: {$value}");
        }

        return (int) $value;
    }

    private function truthy(string $value): bool
    {
        return in_array(Str::lower(trim($value)), ['1', 'evet', 'e', 'true', 'yes', 'x'], true);
    }

    /** Slug ("damla-kehribar") veya yol ("Tesbihler > Kehribar Tesbihler > Damla Kehribar"); son parçanın slug'ı aranır. */
    private function findCategory(string $value): Category
    {
        $parts = array_map(trim(...), explode('>', $value));
        $slug = SlugGenerator::slugify(end($parts));

        return Category::query()->where('slug', $slug)->first()
            ?? throw new InvalidArgumentException("Kategori bulunamadı: {$value} (önce store:import-categories veya panelden ekleyin)");
    }

    private function findOrCreateBrand(string $name): Brand
    {
        $slug = SlugGenerator::slugify($name);

        return Brand::query()->where('slug', $slug)->first()
            ?? Brand::query()->create(['name' => mb_substr($name, 0, 255), 'slug' => $slug]);
    }

    /**
     * attr:{code} kolonları. Seçenekli özelliklerde etiket (birden çoksa "|" ile), evet/hayır, sayı veya metin.
     *
     * @param  array<string, string>  $row
     * @return array<int, mixed>
     */
    private function attributeValues(array $row): array
    {
        $values = [];

        foreach ($row as $key => $raw) {
            if (! str_starts_with($key, 'attr:') || trim($raw) === '') {
                continue;
            }

            $code = substr($key, 5);
            $attribute = $this->attributeCache[$code] ??= Attribute::query()->where('code', $code)->first();
            if (! $attribute instanceof Attribute) {
                throw new InvalidArgumentException("Özellik bulunamadı: {$code}");
            }

            $values[$attribute->id] = match ($attribute->type) {
                AttributeType::Select, AttributeType::Multiselect => array_map(fn (string $label): int => $this->findValue($attribute, $label), $this->list($raw)),
                AttributeType::Boolean => $this->truthy($raw),
                AttributeType::Number => is_numeric(str_replace(',', '.', $raw)) ? $raw : throw new InvalidArgumentException("{$code} sayı olmalı: {$raw}"),
                AttributeType::Text => $raw,
            };
        }

        return $values;
    }

    private function findValue(Attribute $attribute, string $label): int
    {
        $id = AttributeValue::query()->where('attribute_id', $attribute->id)->where('slug', SlugGenerator::slugify($label))->value('id');

        return is_int($id) ? $id : throw new InvalidArgumentException("{$attribute->code} için değer tanımlı değil: {$label} (panelden ekleyin)");
    }

    /**
     * images kolonu ("a.jpg|b.jpg") ya da boşsa klasörde {SKU}.* ve {SKU}-*.* dosyaları (ada göre sıralı).
     *
     * @param  array<string, string>  $row
     * @return list<string>
     */
    private function resolveImages(array $row, string $sku, string $root): array
    {
        if ($root === '') {
            return [];
        }

        $names = $this->list($this->cell($row, 'images'));
        $paths = [];

        if ($names === []) {
            $candidates = glob($root.DIRECTORY_SEPARATOR.'*') ?: [];
            sort($candidates);
            foreach ($candidates as $path) {
                $base = Str::upper(pathinfo($path, PATHINFO_FILENAME));
                if ($base === $sku || str_starts_with($base, $sku.'-')) {
                    $names[] = basename($path);
                }
            }
        }

        foreach ($names as $name) {
            $path = realpath($root.DIRECTORY_SEPARATOR.$name);
            if ($path === false || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR) || ! is_file($path)) {
                throw new InvalidArgumentException("Görsel bulunamadı: {$name}");
            }
            if (! in_array(Str::lower(pathinfo($path, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true)) {
                throw new InvalidArgumentException("Desteklenmeyen görsel türü: {$name} (jpg, png, webp)");
            }
            $paths[] = $path;
        }

        return array_slice($paths, 0, 20);
    }

    /** @return array<string, mixed> Güncellemede SaveProductAction'ın boşa düşüreceği alanların mevcut değerleri */
    private function currentData(Product $product): array
    {
        $locale = store()->defaultLocale();

        return [
            'name' => $product->getTranslation('name', $locale, false),
            'slug' => $product->slug,
            'short_description' => $product->getTranslation('short_description', $locale, false) ?: null,
            'description' => $product->getTranslation('description', $locale, false) ?: null,
            'meta_title' => $product->getTranslation('meta_title', $locale, false) ?: null,
            'meta_description' => $product->getTranslation('meta_description', $locale, false) ?: null,
            'brand_id' => $product->brand_id,
            'primary_category_id' => $product->primary_category_id,
            'categories' => $product->categories()->pluck('categories.id')->all(),
            'vat_rate' => $product->vat_rate,
            'is_featured' => $product->is_featured,
            'video_url' => $product->video_url,
            'status' => $product->status,
            'published_at' => $product->published_at,
        ];
    }

    /** @return array<string, mixed> */
    private function currentVariantData(?ProductVariant $variant): array
    {
        if (! $variant instanceof ProductVariant) {
            return [];
        }

        return [
            'barcode' => $variant->barcode,
            'track_stock' => $variant->track_stock,
            'allow_backorder' => $variant->allow_backorder,
            'backorder_available_at' => $variant->backorder_available_at,
            'weight_grams' => $variant->weight_grams,
            'low_stock_threshold' => $variant->low_stock_threshold,
            'cost_price' => $variant->cost_price,
            'price' => $variant->price,
            'sale_price' => $variant->sale_price,
            'sale_starts_at' => $variant->sale_starts_at,
            'sale_ends_at' => $variant->sale_ends_at,
        ];
    }

    /** @param array<string, string> $row */
    private function updateVariantPricing(ProductVariant $variant, array $row, ?User $user): void
    {
        $price = $this->money($row, 'price') ?? $variant->price;
        $sale = $this->cell($row, 'sale_price');
        $salePrice = $sale === '-' ? null : ($sale !== null ? $this->money($row, 'sale_price') : $variant->sale_price);

        $this->pricing->handle($variant, $price, $salePrice, $variant->sale_starts_at, $variant->sale_ends_at, $user);
    }

    /** @param array<string, string> $row */
    private function updateStock(ProductVariant $variant, array $row, ?User $user): void
    {
        $value = $this->cell($row, 'stock');
        if ($value === null) {
            return;
        }

        $diff = $this->integer($value, 'stock') - $variant->stock_quantity;
        if ($diff !== 0) {
            $this->stock->handle($variant, $diff, StockMovementType::Import, 'CSV içe aktarma', $user);
        }
    }

    /** Test ve şablon için: başlık satırı (CSV). */
    public static function templateHeader(): string
    {
        return implode(';', [...self::COLUMNS, 'attr:material', 'attr:bead_count', 'attr:color', 'attr:handmade']);
    }
}
