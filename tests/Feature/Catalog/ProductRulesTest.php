<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\ReviewActions;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ReviewStatus;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

it('creates a default variant and generates a Turkish slug', function (): void {
    $product = makeProduct(['name' => 'Oltu Taşı Tesbih']);

    expect($product->slug)->toBe('oltu-tasi-tesbih')
        ->and($product->variants()->count())->toBe(1)
        ->and($product->defaultVariant->sku)->not->toBeEmpty();
});

it('makes slugs unique', function (): void {
    makeProduct(['name' => 'Kuka Tesbih']);

    expect(makeProduct(['name' => 'Kuka Tesbih'])->slug)->toBe('kuka-tesbih-2');
});

it('rejects VAT rates not in settings', function (): void {
    makeProduct(['vat_rate' => 18]);
})->throws(CatalogRuleViolation::class);

it('strips dangerous HTML from descriptions', function (): void {
    $product = makeProduct(['description' => '<p>Güzel <strong>tesbih</strong></p><script>alert(1)</script><a href="javascript:alert(1)">x</a><img src=x onerror=alert(1)>']);
    $html = $product->getTranslation('description', 'tr');

    expect($html)->toContain('<strong>tesbih</strong>')
        ->not->toContain('<script')->not->toContain('javascript:')->not->toContain('onerror');
});

it('rejects non YouTube/Vimeo videos', function (): void {
    makeProduct(['video_url' => 'https://evil.example.com/v.mp4']);
})->throws(CatalogRuleViolation::class);

it('always keeps the primary category in the category list', function (): void {
    $cat = resolve(CategoryActions::class)->save(['name' => 'Kehribar']);

    expect(makeProduct(['primary_category_id' => $cat->id])->categories()->pluck('categories.id')->all())->toBe([$cat->id]);
});

it('refuses to publish a product with zero price', function (): void {
    resolve(PublishProductAction::class)->handle(makeProduct(variant: ['price' => Money::zero()]));
})->throws(CatalogRuleViolation::class);

it('publishes and supports scheduled publishing', function (): void {
    $now = makeProduct();
    $later = makeProduct();

    resolve(PublishProductAction::class)->handle($now);
    resolve(PublishProductAction::class)->handle($later, now()->addDay());

    expect(Product::query()->published()->pluck('id')->all())->toBe([$now->id])
        ->and($later->fresh()->status)->toBe(ProductStatus::Published);
});

it('prevents circular category moves and deleting non-empty categories', function (): void {
    $actions = resolve(CategoryActions::class);
    $parent = $actions->save(['name' => 'Tesbihler']);
    $child = $actions->save(['name' => 'Kehribar', 'parent_id' => $parent->id]);

    expect(fn () => $actions->save(['name' => 'Tesbihler', 'parent_id' => $child->id], $parent->fresh()))->toThrow(CatalogRuleViolation::class)
        ->and(fn () => $actions->delete($parent->fresh()))->toThrow(CatalogRuleViolation::class);

    makeProduct(['categories' => [$child->id]]);
    expect(fn () => $actions->delete($child->fresh()))->toThrow(CatalogRuleViolation::class);
});

it('stores reviews as plain text pending approval and updates the rating', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $product = makeProduct();
    $actions = resolve(ReviewActions::class);

    $review = $actions->submit($product, ['author_name' => '<b>Ali</b>', 'rating' => 9, 'body' => '<script>x</script>Harika']);
    expect($review->status)->toBe(ReviewStatus::Pending)
        ->and($review->author_name)->toBe('Ali')
        ->and($review->body)->toBe('xHarika')
        ->and($review->rating)->toBe(5);

    $actions->moderate($review, ReviewStatus::Approved, User::factory()->admin()->create());
    expect($product->fresh()->rating_average)->toBe(500)->and($product->fresh()->reviews_count)->toBe(1);
});
