<?php

declare(strict_types=1);

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customer\Actions\AccountDeletionActions;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAddress;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\User;
use App\Settings\CommerceSettings;
use App\Settings\CustomerSettings;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
    BankAccount::query()->create(['bank_name' => 'Test', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
    $this->product = makeProduct(['name' => 'Kehribar Hesap'], ['price' => Money::parse('300,00'), 'stock' => 10]);
    resolve(PublishProductAction::class)->handle($this->product);
    $this->variant = $this->product->defaultVariant()->first();
});

function addressPayload(array $overrides = []): array
{
    return [
        'label' => 'Ev', 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'phone' => '05321234567', 'province_id' => 34,
        'district' => 'Kadıköy', 'address_line' => 'Moda Caddesi No: 10 Daire 3', 'billing_type' => 'individual', ...$overrides,
    ];
}

function placeOrderAs($test, array $overrides = []): TestResponse
{
    keepCartCookie($test, $test->post('/sepet', ['variant_id' => $test->variant->id]));
    $test->get('/odeme')->assertOk();
    $id = session('checkout_id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::BankTransfer)->quoteHash();

    return $test->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, ...$overrides]));
}

it('registers a customer and sends a verification email', function (): void {
    Notification::fake();

    $this->post('/kayit', [
        'first_name' => 'Ali', 'last_name' => 'Veli', 'email' => ' Ali@Example.com ', 'password' => 'Guclu-Sifre-42',
        'password_confirmation' => 'Guclu-Sifre-42', 'accept_privacy' => '1', 'marketing' => '1',
    ])->assertRedirect('/hesabim');

    $customer = Customer::query()->sole();
    expect($customer->email)->toBe('ali@example.com')
        ->and($customer->uuid)->not->toBeEmpty()
        ->and($customer->marketing_opt_in_at)->not->toBeNull()
        ->and($customer->status)->toBe(CustomerStatus::Active);
    $this->assertAuthenticatedAs($customer, 'customer');
    $this->assertGuest('web');
    Notification::assertSentTo($customer, VerifyEmail::class);
});

it('validates registration', function (array $override, string $field): void {
    Customer::factory()->create(['email' => 'var@example.com']);

    $this->post('/kayit', [
        'first_name' => 'Ali', 'last_name' => 'Veli', 'email' => 'yeni@example.com', 'password' => 'Guclu-Sifre-42',
        'password_confirmation' => 'Guclu-Sifre-42', 'accept_privacy' => '1', ...$override,
    ])->assertSessionHasErrors($field);
    expect(Customer::query()->count())->toBe(1);
})->with([
    'taken email' => [['email' => 'VAR@example.com'], 'email'],
    'short password' => [['password' => 'kisa', 'password_confirmation' => 'kisa'], 'password'],
    'no privacy notice' => [['accept_privacy' => null], 'accept_privacy'],
]);

it('hides registration when disabled', function (): void {
    $s = resolve(CustomerSettings::class);
    $s->registration_enabled = false;
    $s->save();

    $this->get('/kayit')->assertNotFound();
    $this->post('/kayit', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'x@example.com', 'password' => 'Guclu-Sifre-42',
        'password_confirmation' => 'Guclu-Sifre-42', 'accept_privacy' => '1'])->assertNotFound();
    expect(Customer::query()->count())->toBe(0);
});

it('rate limits registration attempts', function (): void {
    foreach (range(1, 5) as $i) {
        $this->post('/kayit', ['email' => "spam{$i}@example.com"]);
    }
    $this->post('/kayit', ['email' => 'spam6@example.com'])->assertTooManyRequests();
});

it('logs in, regenerates the session and refuses suspended accounts', function (): void {
    $customer = Customer::factory()->create(['email' => 'musteri@example.com']);
    $this->get('/giris')->assertOk()->assertSee('Giriş yap');
    $before = session()->getId();

    $this->post('/giris', ['email' => 'MUSTERI@example.com', 'password' => 'gizli-sifre-123'])->assertRedirect('/hesabim');
    $this->assertAuthenticatedAs($customer, 'customer');
    expect(session()->getId())->not->toBe($before)->and($customer->fresh()->last_login_at)->not->toBeNull();

    $this->post('/cikis');
    $customer->forceFill(['status' => 'suspended'])->save();
    $this->post('/giris', ['email' => 'musteri@example.com', 'password' => 'gizli-sifre-123'])->assertSessionHasErrors('email');
    $this->assertGuest('customer');
});

it('rate limits customer login attempts', function (): void {
    Customer::factory()->create(['email' => 'm@example.com']);
    foreach (range(1, 5) as $i) {
        $this->post('/giris', ['email' => 'm@example.com', 'password' => 'yanlis']);
    }
    $this->post('/giris', ['email' => 'm@example.com', 'password' => 'yanlis'])->assertTooManyRequests();
});

it('keeps staff and customer sessions apart', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $this->get('/hesabim')->assertRedirect('/giris');

    $this->app['auth']->forgetGuards();
    $this->actingAs(Customer::factory()->create(), 'customer');
    $this->get('/yonetim')->assertRedirect(); // Filament girişine
    $this->assertGuest('web');
});

it('resets the password without revealing whether the email exists', function (): void {
    Notification::fake();
    $customer = Customer::factory()->create(['email' => 'r@example.com']);

    $known = $this->post('/sifremi-unuttum', ['email' => 'r@example.com']);
    $unknown = $this->post('/sifremi-unuttum', ['email' => 'yok@example.com']);
    expect($known->getStatusCode())->toBe($unknown->getStatusCode());

    $token = null;
    Notification::assertSentTo($customer, ResetPassword::class, function (ResetPassword $n) use (&$token): bool {
        $token = $n->token;

        return true;
    });

    $this->get("/sifre-sifirla/{$token}?email=r@example.com")->assertOk();
    $this->post('/sifre-sifirla', ['token' => $token, 'email' => 'r@example.com', 'password' => 'Yeni-Sifre-99', 'password_confirmation' => 'Yeni-Sifre-99'])
        ->assertRedirect('/giris');
    $this->post('/giris', ['email' => 'r@example.com', 'password' => 'Yeni-Sifre-99'])->assertRedirect('/hesabim');

    // Token tek kullanımlık
    $this->post('/cikis');
    $this->post('/sifre-sifirla', ['token' => $token, 'email' => 'r@example.com', 'password' => 'Baska-Sifre-77', 'password_confirmation' => 'Baska-Sifre-77'])
        ->assertSessionHasErrors('email');
});

it('requires a verified email for order history and claims guest orders on verification', function (): void {
    placeOrderAs($this, ['email' => 'misafir@example.com']);
    $order = Order::query()->sole();
    expect($order->customer_id)->toBeNull();

    $customer = Customer::factory()->unverified()->create(['email' => 'misafir@example.com']);
    $this->actingAs($customer, 'customer');
    $this->get('/hesabim/siparislerim')->assertRedirect('/hesabim/eposta-dogrulama');

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $customer->id, 'hash' => sha1($customer->email)]);
    $this->get($url)->assertRedirect();

    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue()->and($order->fresh()->customer_id)->toBe($customer->id);
    $this->get('/hesabim/siparislerim')->assertOk()->assertSee($order->number);
});

it('manages the address book and blocks other customers addresses', function (): void {
    $me = Customer::factory()->create();
    $other = Customer::factory()->create();
    $this->actingAs($me, 'customer');

    $this->post('/hesabim/adreslerim', addressPayload())->assertRedirect('/hesabim/adreslerim');
    $this->post('/hesabim/adreslerim', addressPayload(['label' => 'İş', 'billing_type' => 'corporate', 'company_name' => 'Tesbih Ltd', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890', 'is_default' => '1']));
    $this->post('/hesabim/adreslerim', addressPayload(['phone' => '123']))->assertSessionHasErrors('phone');

    $home = $me->addresses()->where('label', 'Ev')->sole();
    $work = $me->addresses()->where('label', 'İş')->sole();
    expect($home->phone)->toBe('+905321234567')->and($work->is_default)->toBeTrue()->and($home->fresh()->is_default)->toBeFalse();

    $theirs = CustomerAddress::query()->forceCreate([...collect(addressPayload())->except('phone')->all(), 'phone' => '+905320000000', 'customer_id' => $other->id]);
    $this->get("/hesabim/adreslerim/{$theirs->id}/duzenle")->assertNotFound();
    $this->put("/hesabim/adreslerim/{$theirs->id}", addressPayload(['first_name' => 'Hırsız']))->assertNotFound();
    $this->delete("/hesabim/adreslerim/{$theirs->id}")->assertNotFound();
    expect($theirs->fresh()->first_name)->toBe('Ayşe');

    $this->delete("/hesabim/adreslerim/{$work->id}")->assertRedirect();
    expect($home->fresh()->is_default)->toBeTrue();
});

it('does not open another customers order from the account area', function (): void {
    placeOrderAs($this, ['email' => 'baskasi@example.com']);
    $order = Order::query()->sole();
    $order->forceFill(['customer_id' => Customer::factory()->create()->id])->save();
    $this->flushSession();

    $this->actingAs(Customer::factory()->create(), 'customer');
    $this->get("/hesabim/siparislerim/{$order->number}")->assertNotFound();
    $this->get("/siparis/{$order->number}")->assertNotFound();
});

it('links orders, carts and saved addresses to the signed in customer', function (): void {
    $customer = Customer::factory()->create(['email' => 'uye@example.com']);

    // Misafir sepeti girişte hesaba bağlanır.
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));
    $this->post('/giris', ['email' => 'uye@example.com', 'password' => 'gizli-sifre-123']);
    expect(Cart::query()->sole()->customer_id)->toBe($customer->id);

    $this->get('/odeme')->assertOk()->assertSee('uye@example.com')->assertSee('Bu adresi adres defterime kaydet');
    $id = session('checkout_id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::BankTransfer)->quoteHash();
    $response = $this->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, 'email' => 'uye@example.com', 'save_address' => '1']));

    $order = Order::query()->sole();
    $response->assertRedirectContains('/siparis/'.$order->number);
    expect($order->customer_id)->toBe($customer->id)->and($customer->addresses()->count())->toBe(1);

    $this->get('/hesabim/siparislerim')->assertOk()->assertSee($order->number);
    $this->get("/hesabim/siparislerim/{$order->number}")->assertRedirect('/siparis/'.$order->number);

    // Bir sonraki ödemede form kayıtlı adresle dolar.
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));
    $this->get('/odeme')->assertOk()->assertSee($customer->addresses()->first()->address_line);
});

it('sends guests to login when guest checkout is off', function (): void {
    $s = resolve(CommerceSettings::class);
    $s->guest_checkout = false;
    $s->save();

    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));
    $this->get('/odeme')->assertRedirect('/giris');
});

it('toggles the wishlist', function (): void {
    $this->post("/favoriler/{$this->product->id}")->assertRedirect('/giris');

    $customer = Customer::factory()->create();
    $this->actingAs($customer, 'customer');
    $this->post("/favoriler/{$this->product->id}")->assertSessionHas('account_status', 'Favorilere eklendi.');
    $this->get('/hesabim/favorilerim')->assertOk()->assertSee('Kehribar Hesap');
    $this->post("/favoriler/{$this->product->id}")->assertSessionHas('account_status', 'Favorilerden çıkarıldı.');
    expect($customer->wishlist()->count())->toBe(0);
});

it('updates the profile and asks for the password to change email', function (): void {
    Notification::fake();
    $customer = Customer::factory()->create(['email' => 'eski@example.com']);
    $this->actingAs($customer, 'customer');

    $this->put('/hesabim/bilgilerim', ['first_name' => 'Yeni', 'last_name' => 'Ad', 'email' => 'yeni@example.com'])
        ->assertSessionHasErrorsIn('updateProfileInformation', 'current_password');
    expect($customer->fresh()->email)->toBe('eski@example.com');

    $this->put('/hesabim/bilgilerim', ['first_name' => 'Yeni', 'last_name' => 'Ad', 'email' => 'yeni@example.com', 'phone' => '0532 111 22 33', 'current_password' => 'gizli-sifre-123']);
    $fresh = $customer->fresh();
    expect($fresh->email)->toBe('yeni@example.com')->and($fresh->email_verified_at)->toBeNull()->and($fresh->phone)->toBe('+905321112233');
    Notification::assertSentTo($fresh, VerifyEmail::class);

    $this->put('/hesabim/sifre', ['current_password' => 'yanlis', 'password' => 'Yeni-Sifre-99', 'password_confirmation' => 'Yeni-Sifre-99'])
        ->assertSessionHasErrorsIn('updatePassword', 'current_password');
});

it('asks for the password before privacy tools and exports only own data', function (): void {
    $customer = Customer::factory()->create(['first_name' => 'Zeynep']);
    $other = Customer::factory()->create(['first_name' => 'Başkası']);
    $other->addresses()->forceCreate([...collect(addressPayload(['address_line' => 'Gizli Sokak No 99 Daire 1']))->all(), 'phone' => '+905320000000']);
    $this->actingAs($customer, 'customer');

    $this->get('/hesabim/gizlilik')->assertRedirect('/hesabim/sifre-onayla');
    $this->post('/hesabim/sifre-onayla', ['password' => 'gizli-sifre-123'])->assertRedirect('/hesabim/gizlilik');

    $export = $this->get('/hesabim/gizlilik/verilerim')->assertOk()->assertHeader('Content-Disposition');
    expect($export->getContent())->toContain('Zeynep')->not->toContain('Gizli Sokak')->not->toContain('password');
});

it('deletes accounts after the grace period and keeps order records', function (): void {
    $customer = Customer::factory()->create(['email' => 'sil@example.com']);
    $this->actingAs($customer, 'customer')->withSession(['auth.password_confirmed_at' => time()]);
    placeOrderAs($this, ['email' => 'sil@example.com']);
    $order = Order::query()->sole();

    $this->post('/hesabim/gizlilik/hesabi-sil', ['confirm' => '1'])->assertSessionHas('account_error');
    $order->forceFill(['status' => 'delivered'])->save();

    $this->post('/hesabim/adreslerim', addressPayload());
    $this->post('/hesabim/gizlilik/hesabi-sil', ['confirm' => '1'])->assertRedirect('/hesabim/gizlilik');
    expect($customer->fresh()->status)->toBe(CustomerStatus::PendingDeletion);

    expect(resolve(AccountDeletionActions::class)->processDue())->toBe(0); // süre dolmadı
    $this->travel(15)->days();
    expect(resolve(AccountDeletionActions::class)->processDue())->toBe(1);

    $fresh = $customer->fresh();
    expect($fresh->status)->toBe(CustomerStatus::Anonymized)
        ->and($fresh->email)->toStartWith('deleted+')
        ->and($fresh->password)->toBeNull()
        ->and($fresh->addresses()->count())->toBe(0)
        ->and($order->fresh()->customer_id)->toBeNull()
        ->and($order->fresh()->number)->toBe($order->number);
    $this->assertDatabaseHas('customer_deletion_requests', ['customer_ref' => $fresh->uuid]);
});

it('lets a pending deletion be cancelled', function (): void {
    $customer = Customer::factory()->create();
    resolve(AccountDeletionActions::class)->request($customer);
    $this->actingAs($customer, 'customer')->get('/hesabim')->assertSee('Silme talebini iptal et');
    $this->post('/hesabim/gizlilik/silmeyi-iptal')->assertRedirect('/hesabim');

    $this->travel(30)->days();
    expect(resolve(AccountDeletionActions::class)->processDue())->toBe(0)->and($customer->fresh()->status)->toBe(CustomerStatus::Active);
});

it('shows customers to staff with masked phones and lets admins suspend', function (): void {
    $customer = Customer::factory()->create(['phone' => '+905321234567']);

    $this->actingAs(User::factory()->support()->create());
    $this->get('/yonetim/musteriler')->assertOk()->assertSee($customer->email);
    $this->get("/yonetim/musteriler/{$customer->id}")->assertOk()->assertDontSee('+905321234567')->assertSee('+9053 *** ** 67');

    $this->actingAs(User::factory()->editor()->create());
    $this->get('/yonetim/musteriler')->assertForbidden();

    $this->actingAs(User::factory()->admin()->create());
    Livewire\Livewire::test(ViewCustomer::class, ['record' => $customer->id])
        ->callAction('suspend', ['reason' => 'Sahte siparişler']);
    expect($customer->fresh()->status)->toBe(CustomerStatus::Suspended);
});

it('logs out a customer who gets suspended mid-session', function (): void {
    $customer = Customer::factory()->create();
    $this->actingAs($customer, 'customer');
    $customer->forceFill(['status' => 'suspended'])->save();

    $this->get('/hesabim')->assertRedirect('/giris');
    $this->assertGuest('customer');
});
