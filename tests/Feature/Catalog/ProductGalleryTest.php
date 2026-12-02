<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Shared\ValueObjects\Money;
use App\Support\Install\Doctor;
use App\Support\Media\ImageFormats;
use Database\Seeders\CheckoutSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->seed(CheckoutSeeder::class));

it('renders an accessible zoomable gallery with a full-screen viewer', function (): void {
    Storage::fake('public');
    $product = makeProduct(['name' => 'Galerili Tesbih'], ['price' => Money::parse('100,00'), 'stock' => 1]);
    foreach ([1, 2] as $i) {
        $product->addMedia(UploadedFile::fake()->image("g{$i}.jpg", 1200, 1200))->toMediaCollection('gallery');
    }
    resolve(PublishProductAction::class)->handle($product);

    $html = $this->get('/urun/'.$product->slug)->assertOk()->getContent();

    expect(substr_count($html, 'data-gallery-main'))->toBe(2)
        ->and($html)->toContain('x-data="productGallery(')
        ->toContain('Görseli büyüt: Galerili Tesbih')
        ->toContain('role="dialog" aria-modal="true" aria-label="Ürün görselleri"')
        ->toContain('Önceki görsel')->toContain('Sonraki görsel')
        ->toContain('motion-safe:transition-transform'); // hareket azaltma tercihine uyar
});

it('keeps the placeholder without a viewer trigger when there are no images', function (): void {
    $product = makeProduct(['name' => 'Görselsiz'], ['price' => Money::parse('100,00'), 'stock' => 1]);
    resolve(PublishProductAction::class)->handle($product);

    $this->get('/urun/'.$product->slug)->assertOk()->assertDontSee('data-gallery-main', false);
});

it('serves AVIF sources with WebP fallback when the server supports it', function (bool $enabled): void {
    config(['media-library.avif' => $enabled ? 'auto' : 'false']);
    Storage::fake('public');
    $product = makeProduct(['name' => 'AVIF Tesbih'], ['price' => Money::parse('100,00'), 'stock' => 1]);
    $product->addMedia(UploadedFile::fake()->image('a.jpg', 1000, 1000))->toMediaCollection('gallery');
    resolve(PublishProductAction::class)->handle($product);

    $html = $this->get('/urun/'.$product->slug)->assertOk()->getContent();
    $card = $this->get('/ara')->assertOk()->getContent();

    if ($enabled) {
        expect($html)->toContain('<source type="image/avif"')->toContain('large-avif')->toContain('.webp')
            ->and($card)->toContain('thumb-avif');
    } else {
        expect($html)->not->toContain('image/avif')->and($card)->not->toContain('image/avif');
    }
})->with([true, false])->skip(fn (): bool => ! ImageFormats::avifSupported(), 'Bu ortamda AVIF desteği yok');

it('reports image formats in doctor', function (): void {
    $check = collect(resolve(Doctor::class)->run())->firstWhere('check', 'Görsel biçimleri');
    expect($check['detail'])->toContain('WebP');
});
