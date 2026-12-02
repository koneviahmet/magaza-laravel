<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Brand;
use App\Domain\Content\Models\ContactMessage;
use App\Domain\Customer\Models\Customer;
use App\Models\User;
use App\Support\Security\Turnstile;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('sends security headers and a nonce based CSP on storefront pages', function (): void {
    $response = $this->get('/')->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');

    $csp = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", $csp, $m);

    expect($csp)->toContain("default-src 'self'")->toContain("object-src 'none'")->toContain("frame-ancestors 'self'")
        ->not->toContain("script-src 'self' 'unsafe-inline'")
        ->and($m[1] ?? null)->not->toBeNull();

    // Sayfadaki tüm <script> ve <style> etiketleri bu isteğin nonce'unu taşır.
    $html = $response->getContent();
    preg_match_all('/<(script|style)\b[^>]*>/i', $html, $tags);
    foreach ($tags[0] as $tag) {
        expect($tag)->toContain('nonce="'.$m[1].'"');
    }
    expect($html)->not->toMatch('/\son(click|change|submit|load)="/');
});

it('adds analytics hosts to the CSP only after consent and keeps the panel policy separate', function (): void {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
    expect((string) $this->get('/')->headers->get('Content-Security-Policy'))->not->toContain('googletagmanager');

    $consented = $this->withUnencryptedCookie('cookie_consent', json_encode(['v' => 0, 'a' => true, 'm' => false]))->get('/');
    expect((string) $consented->headers->get('Content-Security-Policy'))->toContain('https://www.googletagmanager.com')->not->toContain('connect.facebook.net');

    $admin = $this->actingAs(User::factory()->admin()->create())->get('/yonetim');
    expect((string) $admin->headers->get('Content-Security-Policy'))->toBe("base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
});

it('can run CSP in report-only mode and accepts violation reports', function (): void {
    config(['security.csp.report_only' => true, 'security.csp.report' => true]);
    $response = $this->get('/');
    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and((string) $response->headers->get('Content-Security-Policy-Report-Only'))->toContain('report-uri /csp-report');

    $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'],
        json_encode(['csp-report' => ['violated-directive' => 'script-src', 'blocked-uri' => 'https://kotu.example/x.js', 'document-uri' => 'https://site.test/urun/a?email=gizli@example.com']]))
        ->assertNoContent();
});

it('requires a valid Turnstile token on public forms when enabled', function (): void {
    config(['security.turnstile' => ['enabled' => true, 'site_key' => '1x00000000000000000000AA', 'secret_key' => '1x0000000000000000000000000000000AA']]);
    Http::fake([Turnstile::URL => Http::sequence()->push(['success' => false, 'error-codes' => ['invalid-input-response']])->push(['success' => true])]);
    $payload = ['name' => 'Ali', 'email' => 'ali@example.com', 'subject' => 'Soru', 'message' => 'Merhaba, bir sorum var.', 'accept_privacy' => '1'];

    $this->get('/iletisim')->assertSee('cf-turnstile', false)->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false);
    expect((string) $this->get('/iletisim')->headers->get('Content-Security-Policy'))->toContain('https://challenges.cloudflare.com');

    $this->post('/iletisim', $payload)->assertSessionHasErrors('turnstile'); // belirteç yok → istek gitmez
    $this->post('/iletisim', [...$payload, 'cf-turnstile-response' => 'XXXX.DUMMY.TOKEN.XXXX'])->assertSessionHasErrors('turnstile');
    $this->post('/iletisim', [...$payload, 'cf-turnstile-response' => 'XXXX.DUMMY.TOKEN.XXXX'])->assertSessionHas('contact_ok');

    expect(ContactMessage::query()->count())->toBe(1);
    Http::assertSent(fn ($r): bool => $r->url() === Turnstile::URL && $r['secret'] === '1x0000000000000000000000000000000AA' && $r['response'] === 'XXXX.DUMMY.TOKEN.XXXX');
    Http::assertSentCount(2);
});

it('protects registration with Turnstile too', function (): void {
    config(['security.turnstile' => ['enabled' => true, 'site_key' => 'k', 'secret_key' => 's']]);
    Http::fake([Turnstile::URL => Http::response(['success' => false])]);

    $this->post('/kayit', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'bot@example.com', 'password' => 'Guclu-Sifre-42',
        'password_confirmation' => 'Guclu-Sifre-42', 'accept_privacy' => '1'])->assertSessionHasErrors('turnstile');
    expect(Customer::query()->count())->toBe(0);
});

it('rejects SVG and other non-image uploads in media collections', function (): void {
    $brand = Brand::query()->create(['name' => 'Marka', 'slug' => 'marka']);
    $svg = tempnam(sys_get_temp_dir(), 'svg').'.svg';
    file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');

    expect(fn () => $brand->addMedia($svg)->toMediaCollection('logo'))
        ->toThrow(FileUnacceptableForCollection::class);
});

it('uses secure session defaults', function (): void {
    expect(config('session.encrypt'))->toBeTrue()
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
});
