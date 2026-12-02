<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\Post;
use App\Domain\Content\Models\PostTag;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Queries\PublicCampaigns;
use App\Domain\Shared\Tax\VatCalculator;
use App\Http\Controllers\Controller;
use App\Settings\MarketingSettings;
use App\Settings\SeoSettings;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use XMLWriter;

/**
 * sitemap.xml, robots.txt ve ürün beslemesi (Google Merchant RSS 2.0 — Meta katalog da aynı biçimi kabul eder).
 * Dizinleme kapalıyken (geliştirme/hazırlık) robots.txt her şeyi engeller ve sitemap boş döner.
 */
class SeoController extends Controller
{
    public function robots(): Response
    {
        $lines = ['User-agent: *'];

        if (! resolve(SeoSettings::class)->allow_indexing) {
            $lines[] = 'Disallow: /';
        } else {
            $admin = trim((string) config('store.admin_path'), '/');
            foreach (["/{$admin}", '/sepet', '/odeme', '/siparis', '/hesabim', '/giris', '/kayit', '/sifremi-unuttum', '/ara', '/livewire'] as $path) {
                $lines[] = "Disallow: {$path}";
            }
            $lines[] = '';
            $lines[] = 'Sitemap: '.route('store.sitemap');
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function sitemap(): StreamedResponse
    {
        $indexing = resolve(SeoSettings::class)->allow_indexing;

        return response()->stream(function () use ($indexing): void {
            $xml = new XMLWriter;
            $xml->openUri('php://output');
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElement('urlset');
            $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

            if ($indexing) {
                $add = function (string $loc, mixed $lastmod = null) use ($xml): void {
                    $xml->startElement('url');
                    $xml->writeElement('loc', $loc);
                    if ($lastmod !== null) {
                        $xml->writeElement('lastmod', $lastmod->toAtomString());
                    }
                    $xml->endElement();
                };

                $add(route('store.home'));
                Category::query()->where('is_active', true)->orderBy('_lft')->each(fn (Category $c) => $add(route('store.category', $c->slug), $c->updated_at));
                Brand::query()->where('is_active', true)->each(fn (Brand $b) => $add(route('store.brand', $b->slug), $b->updated_at));
                Product::query()->visible()->select(['id', 'slug', 'updated_at'])->chunkById(500, fn ($products) => $products->each(fn (Product $p) => $add(route('store.product', $p->slug), $p->updated_at)));
                Page::query()->published()->each(fn (Page $p) => $add($p->url(), $p->updated_at));
                if (Post::query()->published()->exists()) {
                    $add(route('store.blog.index'));
                }
                Post::query()->published()->each(fn (Post $p) => $add($p->url(), $p->updated_at));
                PostTag::query()->whereHas('posts', fn ($q) => $q->published(), '>=', PostTag::MIN_POSTS_FOR_INDEX)
                    ->each(fn (PostTag $t) => $add($t->url()));
                $campaigns = resolve(PublicCampaigns::class)->all();
                if ($campaigns->isNotEmpty()) {
                    $add(route('store.campaigns'));
                }
                $campaigns->each(fn (Promotion $p) => $add(route('store.campaign', (string) $p->slug), $p->updated_at));
            }

            $xml->endElement();
            $xml->endDocument();
            $xml->flush();
        }, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /** Google Merchant beslemesi. Adres gizli anahtar içerir; anahtar yanlışsa veya besleme kapalıysa 404. */
    public function googleFeed(string $token): StreamedResponse
    {
        $settings = resolve(MarketingSettings::class);
        abort_unless($settings->feed_enabled && hash_equals($settings->feed_token, $token), 404);

        return response()->stream(function (): void {
            $xml = new XMLWriter;
            $xml->openUri('php://output');
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElement('rss');
            $xml->writeAttribute('version', '2.0');
            $xml->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
            $xml->startElement('channel');
            $xml->writeElement('title', store()->name());
            $xml->writeElement('link', route('store.home'));
            $xml->writeElement('description', store()->name());

            Product::query()->published()->with(['variants.optionValues.attribute', 'brand', 'media', 'categories'])
                ->chunkById(200, function ($products) use ($xml): void {
                    foreach ($products as $product) {
                        foreach ($product->variants->where('is_active', true) as $variant) {
                            $this->feedItem($xml, $product, $variant);
                        }
                    }
                });

            $xml->endElement();
            $xml->endElement();
            $xml->endDocument();
            $xml->flush();
        }, 200, ['Content-Type' => 'application/xml; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
    }

    private function feedItem(XMLWriter $xml, Product $product, ProductVariant $variant): void
    {
        $variant->setRelation('product', $product);
        $pricing = $variant->pricing();
        $currency = store()->currency()->value;
        $listGross = store()->pricesIncludeVat() ? $pricing->list() : VatCalculator::grossFromNet($pricing->list(), $product->vat_rate);
        $name = (string) $product->getTranslation('name', 'tr');
        $label = $variant->optionValues->isNotEmpty() ? ' - '.$variant->optionLabel() : '';
        $inStock = ! $variant->track_stock || $variant->stock_quantity > 0;

        $xml->startElement('item');
        $xml->writeElement('g:id', $variant->sku);
        $xml->writeElement('g:item_group_id', (string) $product->id);
        $xml->writeElement('g:title', mb_substr($name.$label, 0, 150));
        $xml->writeElement('g:description', mb_substr(trim(strip_tags((string) ($product->getTranslation('short_description', 'tr') ?: $product->getTranslation('description', 'tr') ?: $name))), 0, 5000));
        $xml->writeElement('g:link', route('store.product', $product->slug).($variant->optionValues->isNotEmpty() ? '?v='.$variant->id : ''));
        if ($image = $product->getFirstMediaUrl('gallery')) {
            $xml->writeElement('g:image_link', $image);
        }
        $xml->writeElement('g:availability', $inStock ? 'in_stock' : ($variant->allow_backorder ? 'backorder' : 'out_of_stock'));
        $xml->writeElement('g:price', $listGross->toDecimal().' '.$currency);
        if ($pricing->isOnSale()) {
            $xml->writeElement('g:sale_price', $pricing->gross()->toDecimal().' '.$currency);
        }
        $xml->writeElement('g:condition', 'new');
        if ($product->brand) {
            $xml->writeElement('g:brand', (string) $product->brand->name);
        }
        $barcode = $variant->getAttribute('barcode');
        if ($barcode) {
            $xml->writeElement('g:gtin', (string) $barcode);
        } else {
            $xml->writeElement('g:identifier_exists', 'no');
        }
        $xml->endElement();
    }
}
