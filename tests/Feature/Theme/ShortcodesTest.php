<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Shared\ValueObjects\Money;
use App\Support\Theme\Shortcodes;
use Database\Seeders\CheckoutSeeder;

beforeEach(fn () => $this->seed(CheckoutSeeder::class));

it('renders registered shortcodes in content pages and leaves others untouched', function (): void {
    $cat = resolve(CategoryActions::class)->save(['name' => 'Oltu']);
    $p = makeProduct(['name' => 'Kısa Kod Tesbih', 'primary_category_id' => $cat->id, 'categories' => [$cat->id]], ['price' => Money::parse('10,00'), 'stock' => 1]);
    resolve(PublishProductAction::class)->handle($p);

    $page = resolve(SaveContentAction::class)->page(null, ['title' => 'Kısa kodlar', 'is_published' => true,
        'body' => '<p>[urunler kategori="oltu" adet="2"]</p><p>[buton url="/kampanyalar"]Kampanyalar[/buton]</p><p>[buton url="javascript:alert(1)"]Kötü[/buton]</p><p>[bilinmeyen x="1"]</p>']);

    $this->get($page->url())->assertOk()
        ->assertSee('Kısa Kod Tesbih')
        ->assertSee('<a href="/kampanyalar" class="btn btn-primary not-prose">Kampanyalar</a>', false)
        ->assertDontSee('javascript:', false)
        ->assertSee('[bilinmeyen x="1"]', false);
});

it('escapes plain-text output and limits nesting', function (): void {
    $codes = resolve(Shortcodes::class);
    $codes->register('vurgu', fn (array $a, string $inner): string => '<b>'.$inner.'</b>', 'theme');

    expect((string) $codes->render('[vurgu]<i>x</i>[/vurgu]'))->toBe('&lt;b&gt;&lt;i&gt;x&lt;/i&gt;&lt;/b&gt;');
    $codes->forgetSource('theme');
    expect($codes->names())->not->toContain('vurgu');
});
