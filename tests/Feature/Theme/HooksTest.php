<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Shared\ValueObjects\Money;
use App\Support\Hooks\Hooks;
use App\View\Data\ProductCard;
use Database\Seeders\CheckoutSeeder;
use Illuminate\Support\HtmlString;

beforeEach(fn () => $this->seed(CheckoutSeeder::class));

it('runs actions by priority, escapes plain strings and renders views', function (): void {
    $hooks = resolve(Hooks::class);
    $hooks->addAction('body.open', fn (): string => '<b>kaçışlı</b>', 20, 'plugin:test');
    $hooks->addAction('body.open', fn (): HtmlString => new HtmlString('<i id="ilk">ham</i>'), 5, 'plugin:test');

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('<i id="ilk">ham</i>&lt;b&gt;kaçışlı&lt;/b&gt;')
        ->and((string) $hooks->doAction('body.open'))->toStartWith('<i id="ilk">');

    $hooks->forgetSource('plugin:test');
    expect((string) $hooks->doAction('body.open'))->toBe('');
});

it('filters presentation data but never prices', function (): void {
    $product = makeProduct(['name' => 'Kancalı Tesbih'], ['price' => Money::parse('100,00'), 'stock' => 3]);
    resolve(PublishProductAction::class)->handle($product);
    $hooks = resolve(Hooks::class);

    $hooks->addFilter('product.card', fn (ProductCard $c): ProductCard => $c->withBadge('Tema rozeti', '#123456'), 10, 'plugin:test');
    $this->get('/ara')->assertOk()->assertSee('Tema rozeti');

    // Fiyatı değiştiren süzgeç yok sayılır.
    $hooks->addFilter('product.card', fn (ProductCard $c): ProductCard => new ProductCard($c->id, $c->name, $c->url, $c->image, '₺1,00', null, 0, false, true, false, [], null, 0), 20, 'plugin:test');
    $this->get('/ara')->assertOk()->assertSee('100,00')->assertDontSee('₺1,00');

    $hooks->addFilter('seo.title', fn (string $t): string => $t.' | Ek', 10, 'plugin:test');
    $hooks->addFilter('body.classes', fn (array $c): array => [...$c, 'tema-sinifi'], 10, 'plugin:test');
    $this->get('/')->assertSee('| Ek</title>', false)->assertSee('tema-sinifi', false);
});
