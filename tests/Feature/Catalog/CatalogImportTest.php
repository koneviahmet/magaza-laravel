<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\ImportCategoryTreeAction;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\StockMovement;
use App\Filament\Resources\Catalog\Products\Pages\ListProducts;
use App\Models\User;
use Database\Seeders\CatalogAttributesSeeder;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->seed(CatalogAttributesSeeder::class);
    resolve(ImportCategoryTreeAction::class)->handle(require base_path('sites/tesbih/catalog/categories.php'));
    $this->dir = sys_get_temp_dir().'/import-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->dir.'/img');
});

afterEach(fn () => File::deleteDirectory($this->dir));

function csv(string $dir, array $lines): string
{
    $path = $dir.'/urunler.csv';
    file_put_contents($path, "\xEF\xBB\xBF".implode("\n", $lines)."\n");

    return $path;
}

function png(string $path): void
{
    $img = imagecreatetruecolor(10, 10);
    imagepng($img, $path);
}

it('imports the tesbih category tree idempotently', function (): void {
    expect(Category::query()->where('slug', 'damla-kehribar')->first()?->parent?->slug)->toBe('kehribar-tesbihler');

    $again = resolve(ImportCategoryTreeAction::class)->handle(require base_path('sites/tesbih/catalog/categories.php'));
    expect($again['created'])->toBe(0)->and($this->artisan('store:import-categories', ['--file' => base_path('sites/tesbih/catalog/categories.php')])->run())->toBe(0);
});

it('dry-run validates every row without writing anything', function (): void {
    $file = csv($this->dir, [
        'sku;name;category;price;stock;attr:material;attr:bead_count',
        'TSB-001;Damla Kehribar 33\'lük;Tesbihler > Kehribar Tesbihler > Damla Kehribar;12.500,00;1;Damla Kehribar;33',
        'TSB-002;Bilinmeyen;yok-boyle-kategori;100;1;;',
        'TSB-003;Sıfır fiyat;damla-kehribar;0;1;;',
        'TSB-004;Yanlış özellik;damla-kehribar;100;1;Plastik;',
    ]);

    $this->artisan('store:import-products', ['file' => $file, '--dry-run' => true])
        ->expectsOutputToContain('Kategori bulunamadı')
        ->expectsOutputToContain('price sıfırdan büyük')
        ->expectsOutputToContain('değer tanımlı değil: Plastik')
        ->assertFailed();

    expect(Product::query()->count())->toBe(0)->and(ProductVariant::query()->count())->toBe(0);
});

it('creates products with attributes, stock and images, then updates them by sku', function (): void {
    png($this->dir.'/img/TSB-001.png');
    png($this->dir.'/img/TSB-001-2.png');
    png($this->dir.'/img/TSB-0010.png'); // başka SKU — eşleşmemeli

    $file = csv($this->dir, [
        'sku,name,category,brand,price,sale_price,stock,short_description,attr:material,attr:bead_count,attr:handmade,publish',
        'tsb-001,Damla Kehribar 33\'lük,damla-kehribar,Kehribar Ustası,"12.500,00",,3,Tek parça,Damla Kehribar,33,evet,1',
    ]);

    $this->artisan('store:import-products', ['file' => $file, '--images' => $this->dir.'/img'])->assertSuccessful();

    $product = Product::query()->sole();
    $variant = $product->defaultVariant()->sole();
    expect($variant->sku)->toBe('TSB-001')
        ->and($variant->price->amount)->toBe(1_250_000)
        ->and($variant->stock_quantity)->toBe(3)
        ->and($product->status)->toBe(ProductStatus::Published)
        ->and($product->brand?->slug)->toBe('kehribar-ustasi')
        ->and($product->getMedia('gallery'))->toHaveCount(2)
        ->and($product->attributeValues()->count())->toBe(3);

    // Güncelleme: boş hücreler korunur, stok farkı hareket olarak yazılır, indirim eklenir.
    $update = csv($this->dir, [
        'sku;name;price;sale_price;stock',
        'TSB-001;;13.000,00;11.900,00;5',
    ]);
    $this->artisan('store:import-products', ['file' => $update, '--images' => $this->dir.'/img'])
        ->expectsOutputToContain('0 yeni, 1 güncellendi')
        ->assertSuccessful();

    $product->refresh();
    $variant->refresh();
    expect($product->getTranslation('short_description', 'tr'))->toBe('Tek parça')
        ->and($product->getTranslation('name', 'tr'))->toBe('Damla Kehribar 33\'lük')
        ->and($product->status)->toBe(ProductStatus::Published)
        ->and($variant->price->amount)->toBe(1_300_000)
        ->and($variant->sale_price?->amount)->toBe(1_190_000)
        ->and($variant->stock_quantity)->toBe(5)
        ->and(StockMovement::query()->where('type', StockMovementType::Import)->sum('quantity'))->toEqual(2)
        ->and($product->getMedia('gallery'))->toHaveCount(2);

    // "-" indirimi kaldırır.
    $this->artisan('store:import-products', ['file' => csv($this->dir, ['sku;sale_price', 'TSB-001;-'])])->assertSuccessful();
    expect($variant->refresh()->sale_price)->toBeNull();
});

it('rejects unknown columns, duplicate skus and image paths outside the folder', function (): void {
    $this->artisan('store:import-products', ['file' => csv($this->dir, ['sku;fiyat', 'A;1'])])
        ->expectsOutputToContain('Bilinmeyen kolon')->assertFailed();

    file_put_contents($this->dir.'/gizli.png', 'x');
    $file = csv($this->dir, [
        'sku;name;category;price;images',
        'TSB-9;Bir;damla-kehribar;100;../gizli.png',
        'TSB-9;İki;damla-kehribar;100;',
    ]);
    $this->artisan('store:import-products', ['file' => $file, '--images' => $this->dir.'/img'])
        ->expectsOutputToContain('Görsel bulunamadı: ../gizli.png')
        ->expectsOutputToContain('SKU dosyada tekrar ediyor')
        ->assertFailed();

    expect(Product::query()->count())->toBe(0);
});

it('writes a template file', function (): void {
    $path = $this->dir.'/sablon.csv';
    $this->artisan('store:import-products', ['--template' => $path])->assertSuccessful();
    expect(file_get_contents($path))->toContain('sku;name;category');
});

it('round-trips the catalog: export → import changes nothing, edits apply', function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class, DemoCatalogSeeder::class]);
    $single = Product::query()->where('has_variants', false)->whereHas('categories')->orderBy('id')->firstOrFail();
    $single->forceFill(['name' => ['tr' => '=HYPERLINK("http://kotu.example")']])->save();
    $before = ProductVariant::query()->orderBy('id')->get(['id', 'sku', 'price', 'sale_price', 'stock_quantity'])->toArray();

    $file = $this->dir.'/disa.csv';
    $this->artisan('store:export-products', ['file' => $file])->assertSuccessful();
    $csv = file_get_contents($file);
    expect($csv)->toContain("'=HYPERLINK")->toContain('attr:material');

    $this->artisan('store:import-products', ['file' => $file])->expectsOutputToContain('0 yeni')->assertSuccessful();
    expect(ProductVariant::query()->orderBy('id')->get(['id', 'sku', 'price', 'sale_price', 'stock_quantity'])->toArray())->toEqual($before)
        ->and($single->refresh()->getTranslation('name', 'tr'))->toBe('=HYPERLINK("http://kotu.example")')
        ->and(Product::query()->count())->toBe(5);

    // Excel'de fiyat düzenlenip geri yüklenir.
    $sku = $single->defaultVariant()->value('sku');
    $lines = explode("\n", $csv);
    foreach ($lines as $i => $line) {
        if (str_starts_with($line, $sku.';')) {
            $cells = str_getcsv($line, ';', '"', '');
            $cells[5] = '999,90';
            $lines[$i] = implode(';', array_map(fn ($c): string => '"'.str_replace('"', '""', $c).'"', $cells));
        }
    }
    file_put_contents($file, implode("\n", $lines));
    $this->artisan('store:import-products', ['file' => $file])->assertSuccessful();
    expect($single->defaultVariant()->first()->price->amount)->toBe(99_990);
});

it('downloads the product csv from the panel', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->editor()->create());

    Livewire\Livewire::test(ListProducts::class)
        ->callAction('export')->assertFileDownloaded();
});
