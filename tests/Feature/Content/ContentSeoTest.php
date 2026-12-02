<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Content\Actions\MenuBuilder;
use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Content\Models\ContactMessage;
use App\Domain\Content\Models\Menu;
use App\Domain\Content\Models\NewsletterSubscriber;
use App\Domain\Content\Models\PostTag;
use App\Domain\Content\Models\Redirect;
use App\Domain\Content\Notifications\ConfirmNewsletterSubscription;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Resources\Content\Pages\ManagePages;
use App\Filament\Resources\Content\Pages\ManagePosts;
use App\Models\User;
use App\Settings\MarketingSettings;
use App\Settings\SeoSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->content = resolve(SaveContentAction::class);
});

function setting(string $class, array $values): void
{
    $s = resolve($class);
    foreach ($values as $k => $v) {
        $s->{$k} = $v;
    }
    $s->save();
}

it('publishes pages with sanitized html and redirects old addresses', function (): void {
    $page = $this->content->page(null, ['title' => 'Hakkımızda', 'body' => '<p>Biz <strong>tesbih</strong> ustasıyız</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>', 'is_published' => false]);
    expect($page->slug)->toBe('hakkimizda');
    $this->get('/sayfa/hakkimizda')->assertNotFound();

    $this->content->page($page, ['title' => 'Hakkımızda', 'body' => $page->getTranslation('body', 'tr'), 'is_published' => true]);
    $this->get('/sayfa/hakkimizda')->assertOk()->assertSee('<strong>tesbih</strong>', false)
        ->assertDontSee('<script>alert(1)', false)->assertDontSee('javascript:', false)->assertSee('"BreadcrumbList"', false);

    $this->content->page($page->fresh(), ['title' => 'Biz kimiz', 'slug' => 'biz-kimiz', 'is_published' => true]);
    $this->get('/sayfa/hakkimizda?ref=x')->assertRedirect('/sayfa/biz-kimiz?ref=x')->assertStatus(301);
    expect(Redirect::query()->sole()->hits)->toBe(1);

    // Geri alınırsa döngü oluşmaz.
    $this->content->page($page->fresh(), ['title' => 'Hakkımızda', 'slug' => 'hakkimizda', 'is_published' => true]);
    $this->get('/sayfa/hakkimizda')->assertOk();
    $this->get('/sayfa/biz-kimiz')->assertRedirect('/sayfa/hakkimizda');
});

it('redirects old product addresses after a slug change', function (): void {
    $product = makeProduct(['name' => 'Eski Ad Tesbih']);
    resolve(PublishProductAction::class)->handle($product);
    $old = $product->slug;
    $product->update(['slug' => 'yeni-ad-tesbih']);

    $this->get("/urun/{$old}")->assertStatus(301)->assertRedirect('/urun/yeni-ad-tesbih');
});

it('handles manual 301 and 410 rules without touching live pages', function (): void {
    Redirect::query()->create(['source_path' => '/Eski-Katalog/', 'target' => '/ara', 'status_code' => 301]);
    Redirect::query()->create(['source_path' => '/kaldirildi', 'status_code' => 410]);
    Redirect::query()->create(['source_path' => '/kotu', 'target' => 'javascript:alert(1)', 'status_code' => 301]);
    Redirect::query()->create(['source_path' => '/blog', 'target' => '/ara', 'status_code' => 301]);

    $this->get('/eski-katalog')->assertRedirect('/ara');
    $this->get('/kaldirildi')->assertStatus(410);
    $this->get('/kotu')->assertNotFound();
    $this->get('/blog')->assertOk(); // var olan sayfa yönlendirilmez
});

it('lists only published blog posts and marks them up as articles', function (): void {
    $this->content->post(null, ['title' => 'Kehribar nasıl anlaşılır?', 'body' => '<p>'.str_repeat('kelime ', 450).'</p>', 'excerpt' => 'Gerçek kehribar ipuçları', 'published_at' => now()->subDay()]);
    $this->content->post(null, ['title' => 'Taslak yazı', 'published_at' => null]);
    $this->content->post(null, ['title' => 'Gelecek yazı', 'published_at' => now()->addDay()]);

    $this->get('/blog')->assertOk()->assertSee('Kehribar nasıl anlaşılır?')->assertDontSee('Taslak yazı')->assertDontSee('Gelecek yazı');
    $this->get('/blog/kehribar-nasil-anlasilir')->assertOk()->assertSee('"BlogPosting"', false)->assertSee('3 dk okuma');
    $this->get('/blog/taslak-yazi')->assertNotFound();
});

it('builds menus from the panel and hides unsafe or unpublished links', function (): void {
    $page = $this->content->page(null, ['title' => 'SSS', 'is_published' => true]);
    $draft = $this->content->page(null, ['title' => 'Gizli', 'is_published' => false]);
    $menu = Menu::query()->create(['location' => 'header', 'name' => 'Üst']);
    $menu->items()->createMany([
        ['label' => 'Sıkça sorulanlar', 'link_type' => 'page', 'linkable_id' => $page->id, 'sort_order' => 1],
        ['label' => 'Taslak', 'link_type' => 'page', 'linkable_id' => $draft->id, 'sort_order' => 2],
        ['label' => 'Kötü', 'link_type' => 'url', 'url' => 'javascript:alert(1)', 'sort_order' => 3],
        ['label' => 'Blog', 'link_type' => 'route', 'route_name' => 'store.blog.index', 'sort_order' => 4],
    ]);

    expect(array_column(MenuBuilder::for('header'), 'name'))->toBe(['Sıkça sorulanlar', 'Blog']);
    $this->get('/')->assertSee('Sıkça sorulanlar')->assertDontSee('javascript:alert', false);

    // Sayfa yayına alınınca menü önbelleği yenilenir.
    $this->content->page($draft, ['title' => 'Gizli', 'is_published' => true]);
    expect(array_column(MenuBuilder::for('header'), 'name'))->toContain('Taslak');
});

it('serves robots.txt and sitemap.xml according to the indexing setting', function (): void {
    $product = makeProduct(['name' => 'Haritada Tesbih']);
    resolve(PublishProductAction::class)->handle($product);
    $this->content->page(null, ['title' => 'İade koşulları', 'is_published' => true]);

    setting(SeoSettings::class, ['allow_indexing' => false]);
    expect($this->get('/robots.txt')->assertOk()->getContent())->toContain("Disallow: /\n");
    expect($this->get('/sitemap.xml')->assertOk()->streamedContent())->not->toContain('<loc>');

    setting(SeoSettings::class, ['allow_indexing' => true]);
    expect($this->get('/robots.txt')->getContent())->toContain('Disallow: /odeme')->toContain('Sitemap: '.url('/sitemap.xml'));
    expect($this->get('/sitemap.xml')->streamedContent())->toContain('/urun/'.$product->slug)->toContain('/sayfa/iade-kosullari');
});

it('protects the product feed with a secret and lists prices', function (): void {
    $product = makeProduct(['name' => 'Besleme Tesbih'], ['price' => Money::parse('1.000,00'), 'stock' => 3]);
    resolve(PublishProductAction::class)->handle($product);
    resolve(UpdateVariantPricingAction::class)->handle($product->defaultVariant()->first(), Money::parse('1.000,00'), Money::parse('800,00'));
    $token = resolve(MarketingSettings::class)->feed_token;

    $this->get("/besleme/google/{$token}.xml")->assertNotFound(); // kapalı
    setting(MarketingSettings::class, ['feed_enabled' => true]);
    $this->get('/besleme/google/'.str_repeat('a', 32).'.xml')->assertNotFound();

    $xml = $this->get("/besleme/google/{$token}.xml")->assertOk()->streamedContent();
    expect($xml)->toContain('<g:title>Besleme Tesbih</g:title>')->toContain('<g:price>1000.00 TRY</g:price>')
        ->toContain('<g:sale_price>800.00 TRY</g:sale_price>')->toContain('<g:availability>in_stock</g:availability>');
});

it('loads tracking tags only with consent and valid ids', function (): void {
    setting(MarketingSettings::class, ['ga4_measurement_id' => 'G-TEST1234', 'meta_pixel_id' => '1234567890']);

    $this->get('/')->assertDontSee('googletagmanager.com', false)->assertDontSee('fbevents.js', false)
        ->assertSee('"Organization"', false)->assertSee('"SearchAction"', false);

    $this->withUnencryptedCookie('cookie_consent', json_encode(['analytics' => true, 'marketing' => false]))
        ->get('/')->assertSee('gtag/js?id=G-TEST1234', false)->assertDontSee('fbevents.js', false);

    setting(MarketingSettings::class, ['ga4_measurement_id' => 'G-1\');alert(1);//']);
    $this->withUnencryptedCookie('cookie_consent', json_encode(['analytics' => true]))->get('/')->assertDontSee('alert(1)', false);
});

it('subscribes to the newsletter with double opt-in and the same answer for everyone', function (): void {
    Notification::fake();

    $this->post('/bulten', ['email' => 'Abone@Example.com', 'consent' => '1'])->assertSessionHas('newsletter_ok');
    $subscriber = NewsletterSubscriber::query()->sole();
    expect($subscriber->email)->toBe('abone@example.com')->and($subscriber->status)->toBe('pending');
    Notification::assertSentTo($subscriber, ConfirmNewsletterSubscription::class);

    $this->get("/bulten/onay/{$subscriber->id}")->assertForbidden();
    $this->get(URL::temporarySignedRoute('store.newsletter.confirm', now()->addHour(), ['subscriber' => $subscriber->id]))->assertOk();
    expect($subscriber->fresh()->status)->toBe('confirmed');

    Notification::fake();
    $this->post('/bulten', ['email' => 'abone@example.com', 'consent' => '1'])->assertSessionHas('newsletter_ok');
    Notification::assertNothingSent();

    $this->post('/bulten', ['email' => 'bot@example.com', 'consent' => '1', 'website' => 'http://spam'])->assertSessionHas('newsletter_ok');
    expect(NewsletterSubscriber::query()->count())->toBe(1);

    $this->get(ConfirmNewsletterSubscription::unsubscribeUrl($subscriber))->assertOk();
    expect($subscriber->fresh()->status)->toBe('unsubscribed');
});

it('stores contact messages, ignores bots and rate limits', function (): void {
    $payload = ['name' => 'Mehmet', 'email' => 'm@example.com', 'subject' => 'Kargo', 'message' => '<b>Siparişim</b> ne zaman gelir?', 'accept_privacy' => '1'];

    $this->get('/iletisim')->assertOk()->assertSee('Mesajınız');
    $this->post('/iletisim', $payload)->assertSessionHas('contact_ok');
    $this->post('/iletisim', [...$payload, 'website' => 'x'])->assertSessionHas('contact_ok');
    $this->post('/iletisim', [...$payload, 'message' => 'kısa'])->assertSessionHasErrors('message');

    expect(ContactMessage::query()->count())->toBe(1)->and(ContactMessage::query()->first()->message)->toBe('Siparişim ne zaman gelir?');

    $this->post('/iletisim', $payload)->assertTooManyRequests();
});

it('restricts content screens to content staff', function (): void {
    $this->actingAs(User::factory()->support()->create());
    $this->get('/yonetim/sayfalar')->assertForbidden();
    $this->get('/yonetim/iletisim-mesajlari')->assertOk();

    $this->actingAs(User::factory()->editor()->create());
    foreach (['sayfalar', 'blog', 'menuler', 'yonlendirmeler'] as $path) {
        $this->get("/yonetim/{$path}")->assertOk();
    }

    Livewire::test(ManagePages::class)
        ->callAction('create', ['title' => 'Kargo bilgileri', 'body' => '<p>3 iş günü</p><img src=x onerror=alert(1)>', 'template' => 'default', 'is_published' => true]);
    $this->get('/sayfa/kargo-bilgileri')->assertOk()->assertSee('3 iş günü')->assertDontSee('onerror', false);
});

it('tags blog posts, merges spellings and lists posts by tag', function (): void {
    $a = $this->content->post(null, ['title' => 'Damla kehribar', 'body' => '<p>a</p>', 'published_at' => now()->subDay(), 'tags' => ['Kehribar', ' kehribar ', 'Bakım', '<b>x</b>']]);
    $this->content->post(null, ['title' => 'Sıkma kehribar', 'body' => '<p>b</p>', 'published_at' => now()->subHour(), 'tags' => ['KEHRİBAR']]);
    $this->content->post(null, ['title' => 'Taslak etiketli', 'published_at' => null, 'tags' => ['Bakım']]);

    expect(PostTag::query()->pluck('slug')->sort()->values()->all())->toBe(['bakim', 'kehribar', 'x'])
        ->and($a->tags()->count())->toBe(3);

    setting(SeoSettings::class, ['allow_indexing' => true]);
    $this->get($a->url())->assertOk()->assertSee('#Kehribar')->assertSee('/blog/etiket/kehribar', false);
    $this->get('/blog/etiket/kehribar')->assertOk()->assertSee('Damla kehribar')->assertSee('Sıkma kehribar')
        ->assertDontSee('noindex', false);
    $this->get('/blog/etiket/bakim')->assertOk()->assertSee('noindex', false)->assertDontSee('Taslak etiketli'); // tek yazı → noindex
    $this->get('/blog/etiket/yok')->assertNotFound();

    $xml = $this->get('/sitemap.xml')->streamedContent();
    expect($xml)->toContain('/blog/etiket/kehribar')->not->toContain('/blog/etiket/bakim');

    // Etiketsiz kaydetme etiketleri korur; boş liste temizler.
    $this->content->post($a, ['title' => 'Damla kehribar', 'body' => '<p>a</p>', 'published_at' => now()->subDay()]);
    expect($a->tags()->count())->toBe(3);
    $this->content->post($a, ['title' => 'Damla kehribar', 'body' => '<p>a</p>', 'published_at' => now()->subDay(), 'tags' => []]);
    expect($a->tags()->count())->toBe(0);
});

it('edits post tags from the panel', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $post = $this->content->post(null, ['title' => 'Panel yazısı', 'body' => '<p>a</p>', 'published_at' => now(), 'tags' => ['Oltu']]);

    Livewire::test(ManagePosts::class)
        ->callTableAction('edit', $post, data: ['tags' => ['Oltu', 'Erzurum']])
        ->assertHasNoTableActionErrors();

    expect($post->tags()->pluck('name')->all())->toBe(['Erzurum', 'Oltu']);
});
