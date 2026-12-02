<?php

declare(strict_types=1);

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Notifications\AccountSecurityChanged;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    Notification::fake();
    $this->customer = Customer::factory()->create(['email' => 'iki@example.com']);
});

function totp(Customer $c): string
{
    return (new Google2FA)->getCurrentOtp(decrypt($c->fresh()->two_factor_secret));
}

it('requires password confirmation and a valid code before 2FA is on', function (): void {
    $this->actingAs($this->customer, 'customer');

    $this->get('/hesabim/guvenlik')->assertRedirect('/hesabim/sifre-onayla');
    $this->withSession(['auth.password_confirmed_at' => time()]);

    $this->get('/hesabim/guvenlik')->assertOk()->assertSee('İki adımlı doğrulamayı aç');
    $this->post('/hesabim/iki-adimli-dogrulama')->assertRedirect();
    expect($this->customer->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse(); // onay bekliyor

    $this->get('/hesabim/guvenlik')->assertOk()->assertSee('Kurulum bekliyor')->assertSee('<svg', false);
    $this->post('/hesabim/iki-adimli-dogrulama/onayla', ['code' => '000000'])->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');
    expect($this->customer->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $this->post('/hesabim/iki-adimli-dogrulama/onayla', ['code' => totp($this->customer)])->assertSessionHasNoErrors();
    expect($this->customer->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    Notification::assertSentTo($this->customer, AccountSecurityChanged::class, fn ($n): bool => $n->twoFactorEnabled);

    // Kurtarma kodları yalnızca onaydan hemen sonra gösterilir.
    $codes = $this->customer->fresh()->recoveryCodes();
    $this->withSession(['status' => 'two-factor-authentication-confirmed'])->get('/hesabim/guvenlik')->assertSee($codes[0]);
    $this->withSession(['status' => null])->get('/hesabim/guvenlik')->assertDontSee($codes[0])->assertDontSee('Kurulum bekliyor');
});

it('asks for the code at login and accepts a recovery code once', function (): void {
    $this->actingAs($this->customer, 'customer')->withSession(['auth.password_confirmed_at' => time()]);
    $this->post('/hesabim/iki-adimli-dogrulama');
    $this->post('/hesabim/iki-adimli-dogrulama/onayla', ['code' => totp($this->customer)]);
    $this->post('/cikis');

    $this->post('/giris', ['email' => 'iki@example.com', 'password' => 'gizli-sifre-123'])->assertRedirect('/giris/iki-adimli-dogrulama');
    $this->assertGuest('customer');
    $this->get('/giris/iki-adimli-dogrulama')->assertOk()->assertSee('kurtarma koduyla gir');

    $this->post('/giris/iki-adimli-dogrulama', ['code' => '111111'])->assertSessionHasErrors('code');
    $this->assertGuest('customer');

    $recovery = $this->customer->fresh()->recoveryCodes()[0];
    $this->post('/giris/iki-adimli-dogrulama', ['recovery_code' => $recovery])->assertRedirect('/hesabim');
    $this->assertAuthenticatedAs($this->customer->fresh(), 'customer');
    expect($this->customer->fresh()->recoveryCodes())->not->toContain($recovery);
});

it('notifies only when an active 2FA is turned off', function (): void {
    $this->actingAs($this->customer, 'customer')->withSession(['auth.password_confirmed_at' => time()]);

    $this->post('/hesabim/iki-adimli-dogrulama');
    $this->delete('/hesabim/iki-adimli-dogrulama'); // onaylanmamış kurulumu iptal
    Notification::assertNothingSent();

    $this->post('/hesabim/iki-adimli-dogrulama');
    $this->post('/hesabim/iki-adimli-dogrulama/onayla', ['code' => totp($this->customer)]);
    $this->delete('/hesabim/iki-adimli-dogrulama');
    expect($this->customer->fresh()->two_factor_secret)->toBeNull();
    Notification::assertSentTo($this->customer, AccountSecurityChanged::class, fn ($n): bool => ! $n->twoFactorEnabled);

    // Şifre onayı sonrası GET ile dönülen adres güvenlik sayfasına gider (Fortify uçları ezilmez).
    $this->get('/hesabim/iki-adimli-dogrulama')->assertRedirect('/hesabim/guvenlik');
});

it('rate limits code attempts at login', function (): void {
    $this->customer->forceFill(['two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => encrypt(json_encode(['a-b']))])->save();
    $this->post('/giris', ['email' => 'iki@example.com', 'password' => 'gizli-sifre-123'])->assertRedirect('/giris/iki-adimli-dogrulama');

    foreach (range(1, 5) as $i) {
        $this->post('/giris/iki-adimli-dogrulama', ['code' => '000000']);
    }
    $this->post('/giris/iki-adimli-dogrulama', ['code' => '000000'])->assertStatus(429);
});

it('does not attach a cart to a customer that no longer exists', function (): void {
    $product = makeProduct(['name' => 'Oturum Testi'], ['price' => Money::parse('10,00'), 'stock' => 5]);
    resolve(PublishProductAction::class)->handle($product);

    // Oturumda kalmış ama veritabanından silinmiş müşteri kimliği (guard id() bu değere düşer).
    $this->withSession([auth('customer')->getName() => 999_999]);
    $this->post('/sepet', ['variant_id' => $product->defaultVariant()->value('id')])->assertRedirect('/sepet');

    expect(Cart::query()->sole()->customer_id)->toBeNull();
});
