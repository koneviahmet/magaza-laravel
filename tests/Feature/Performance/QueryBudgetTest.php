<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Catalog\Models\Product;
use App\Domain\Shared\ValueObjects\Money;
use App\Settings\CommerceSettings;
use App\Settings\SeoSettings;
use Database\Seeders\CheckoutSeeder;

/*
 * Sorgu bütçesi (Faz 15): sayfa maliyeti ürün sayısıyla BÜYÜMEMELİ (N+1 yok) ve üst sınırın altında kalmalı.
 * Strict mode tembel yüklemeyi zaten yakalar; bu testler döngü içinde açıkça çalışan sorguları da yakalar.
 */
beforeEach(function (): void {
    $this->seed(CheckoutSeeder::class);
    $this->category = resolve(CategoryActions::class)->save(['name' => 'Tesbihler']);
    $settings = resolve(CommerceSettings::class);
    $settings->show_lowest_price_30_days = true;
    $settings->save();
});

function seedProducts($test, int $count): void
{
    foreach (range(1, $count) as $i) {
        $p = makeProduct(['name' => "Bütçe Tesbih {$i}", 'categories' => [$test->category->id], 'primary_category_id' => $test->category->id], ['price' => Money::parse('500,00'), 'stock' => 5]);
        resolve(PublishProductAction::class)->handle($p);
        if ($i % 3 === 0) { // bazıları indirimde (30 gün en düşük fiyat sorgusu)
            resolve(UpdateVariantPricingAction::class)->handle($p->defaultVariant()->first(), Money::parse('500,00'), Money::parse('400,00'));
        }
    }
}

it('keeps listing pages flat as the catalog grows', function (string $url): void {
    seedProducts($this, 3);
    $this->get($url)->assertOk(); // ısınma: önbellekler
    $small = countQueries(fn () => $this->get($url)->assertOk());

    seedProducts($this, 12);
    $this->get($url)->assertOk();
    $large = countQueries(fn () => $this->get($url)->assertOk());

    expect($large)->toBe($small)->toBeLessThanOrEqual(30);
})->with([
    'home' => '/',
    'category' => '/kategori/tesbihler',
    'search' => '/ara',
]);

it('renders a product page within budget', function (): void {
    seedProducts($this, 6);
    $url = '/urun/'.Product::query()->latest('id')->value('slug');
    $this->get($url)->assertOk();

    expect(countQueries(fn () => $this->get($url)->assertOk()))->toBeLessThanOrEqual(30);
});

it('serves the sitemap without loading every product into memory', function (): void {
    seedProducts($this, 5);
    $settings = resolve(SeoSettings::class);
    $settings->allow_indexing = true;
    $settings->save();

    expect(substr_count($this->get('/sitemap.xml')->streamedContent(), '/urun/'))->toBe(5);
});

it('allows images from the media CDN when media lives on a remote disk', function (): void {
    expect((string) $this->get('/')->headers->get('Content-Security-Policy'))->not->toContain('cdn.example.com');

    config(['media-library.disk_name' => 's3', 'filesystems.disks.s3.url' => 'https://cdn.example.com/medya']);
    expect((string) $this->get('/')->headers->get('Content-Security-Policy'))->toContain("img-src 'self' data: blob: https://cdn.example.com");
});

it('ships Alpine alone on the storefront instead of the Livewire bundle', function (): void {
    $this->get('/')->assertOk()->assertDontSee('livewire.js', false)->assertDontSee('livewire.min.js', false);
});
