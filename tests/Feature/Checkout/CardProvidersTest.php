<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Drivers\Iyzico\IyzicoClient;
use App\Domain\Payment\Drivers\Iyzico\IyzicoGateway;
use App\Domain\Payment\Drivers\PayTR\PayTRGateway;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\PaymentManager;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Clusters\Settings\Pages\ManagePaymentSettings;
use App\Models\User;
use App\Settings\PaymentSettings;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\FakeIyzicoClient;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
    $product = makeProduct(['name' => 'Kehribar Kart'], ['price' => Money::parse('1.299,90'), 'stock' => 3]);
    resolve(PublishProductAction::class)->handle($product);
    $this->variant = $product->defaultVariant()->first();
});

function useProvider(string $code, array $settings): void
{
    $s = resolve(PaymentSettings::class);
    $s->fill(['card_gateway' => $code, ...$settings])->save();
}

function cardCheckout($test): TestResponse
{
    keepCartCookie($test, $test->post('/sepet', ['variant_id' => $test->variant->id]));
    $test->get('/odeme')->assertOk();
    $id = session('checkout_id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::Card)->quoteHash();

    return $test->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, 'payment_method' => 'card']));
}

// ---------- iyzico ----------

function useIyzico($test): FakeIyzicoClient
{
    useProvider('iyzico', ['iyzico_api_key' => 'api', 'iyzico_secret_key' => 'test-secret', 'iyzico_sandbox' => true]);
    $client = new FakeIyzicoClient('test-secret');
    app()->instance(IyzicoClient::class, $client);

    return $client;
}

it('hides card payments until the chosen provider has keys', function (): void {
    useProvider('iyzico', ['iyzico_api_key' => null, 'iyzico_secret_key' => null]);

    expect(resolve(PaymentManager::class)->availableMethods(Money::parse('100'), null))->not->toContain(PaymentMethod::Card);
});

it('starts an iyzico checkout form with a basket that adds up', function (): void {
    $client = useIyzico($this);

    cardCheckout($this)->assertRedirect('https://sandbox-cpp.iyzipay.com?token=tok_'.Payment::query()->value('reference'));

    $req = $client->lastRequest;
    $order = Order::query()->firstOrFail();
    $sum = array_sum(array_map(fn ($b): ?int => IyzicoGateway::kurus($b->getPrice()), $req->getBasketItems()));

    expect($req->getPrice())->toBe($order->grand_total->toDecimal())  // 1299.90 + 79.90? (1.500 altı) kargo
        ->and($sum)->toBe($order->grand_total->amount)
        ->and($req->getCallbackUrl())->toEndWith('/odeme/donus/iyzico')
        ->and($req->getBuyer()->getIdentityNumber())->toBe('11111111111')
        ->and($req->getConversationId())->toBe(Payment::query()->value('reference'));
});

it('confirms an iyzico payment after retrieving and verifying it', function (): void {
    useIyzico($this);
    cardCheckout($this);
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/donus/iyzico', ['token' => 'tok_'.$payment->reference])->assertRedirectContains('/goruntule');

    $order = Order::query()->firstOrFail();
    expect($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->status)->toBe(OrderStatus::Confirmed)
        ->and($payment->fresh()->provider_payment_id)->toBe('22416035')
        ->and($payment->fresh()->card_last_four)->toBe('0008')
        ->and($payment->fresh()->is_test)->toBeTrue();
});

it('rejects an iyzico result with a bad signature', function (): void {
    $client = useIyzico($this);
    cardCheckout($this);
    $client->tamperSignature = true;

    $this->post('/odeme/donus/iyzico', ['token' => 'tok_'.Payment::query()->value('reference')])->assertStatus(400);
    expect(Order::query()->first()->payment_status)->toBe(PaymentStatus::Pending);
});

it('marks a declined iyzico payment as failed', function (): void {
    $client = useIyzico($this);
    cardCheckout($this);
    $client->retrieveOverrides = ['paymentStatus' => 'FAILURE', 'errorMessage' => 'Kart limiti yetersiz'];

    $this->post('/odeme/donus/iyzico', ['token' => 'tok_'.Payment::query()->value('reference')]);

    expect(Payment::query()->first()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and(Payment::query()->first()->failure_message)->toBe('Kart limiti yetersiz')
        ->and(Order::query()->first()->status)->toBe(OrderStatus::PendingPayment);
});

it('holds iyzico payments in fraud review', function (): void {
    $client = useIyzico($this);
    cardCheckout($this);
    $client->retrieveOverrides = ['fraudStatus' => 0];

    $this->post('/odeme/donus/iyzico', ['token' => 'tok_'.Payment::query()->value('reference')]);

    expect(Payment::query()->first()->status)->toBe(PaymentAttemptStatus::NeedsReview)
        ->and(Order::query()->first()->payment_status)->toBe(PaymentStatus::NeedsReview);
});

it('normalizes prices for iyzico signatures as documented', function (): void {
    expect(IyzicoGateway::normalize('50.00'))->toBe('50')
        ->and(IyzicoGateway::normalize('10.50'))->toBe('10.5')
        ->and(IyzicoGateway::normalize('10.510'))->toBe('10.51')
        ->and(IyzicoGateway::normalize('1299.9'))->toBe('1299.9');
});

// ---------- PayTR ----------

function usePaytr(): void
{
    useProvider('paytr', ['paytr_merchant_id' => '123456', 'paytr_merchant_key' => 'KEY123', 'paytr_merchant_salt' => 'SALT456', 'paytr_test_mode' => true]);
    Http::fake([PayTRGateway::TOKEN_URL => Http::response(['status' => 'success', 'token' => 'paytrtoken123'])]);
}

function paytrNotify(Payment $payment, string $status, ?int $total = null, ?string $hash = null): array
{
    $total ??= $payment->amount->amount;

    return [
        'merchant_oid' => $payment->reference, 'status' => $status, 'total_amount' => (string) $total,
        'payment_amount' => (string) $payment->amount->amount, 'payment_type' => 'card', 'currency' => 'TL', 'test_mode' => '1',
        // Doküman: base64(hmac_sha256(merchant_oid . merchant_salt . status . total_amount, merchant_key))
        'hash' => $hash ?? base64_encode(hash_hmac('sha256', $payment->reference.'SALT456'.$status.$total, 'KEY123', true)),
    ];
}

it('requests a PayTR token with the documented hash and shows the iframe', function (): void {
    usePaytr();

    $response = cardCheckout($this);
    $payment = Payment::query()->firstOrFail();
    $order = Order::query()->firstOrFail();

    Http::assertSent(function (HttpRequest $request) use ($payment, $order): bool {
        $d = $request->data();
        // Dokümandaki sırayla bağımsız yeniden hesap:
        $hashStr = '123456'.$d['user_ip'].$payment->reference.$d['email'].$order->grand_total->amount.$d['user_basket'].$d['no_installment'].$d['max_installment'].'TL'.'1';
        $expected = base64_encode(hash_hmac('sha256', $hashStr.'SALT456', 'KEY123', true));

        return $request->url() === PayTRGateway::TOKEN_URL
            && $d['paytr_token'] === $expected
            && $d['payment_amount'] === (string) $order->grand_total->amount
            && $d['merchant_oid'] === $payment->reference
            && ctype_alnum($d['merchant_oid'])
            && $d['test_mode'] === '1'
            && ! isset($d['merchant_key']) && ! isset($d['merchant_salt']) // anahtarlar asla gönderilmez
            && count(json_decode(base64_decode($d['user_basket']), true)) === 2; // ürün + kargo
    });

    $this->get($response->headers->get('Location'))->assertOk()
        ->assertSee('https://www.paytr.com/odeme/guvenli/paytrtoken123', false)
        ->assertSee('iframeResizer.min.js', false);
});

it('confirms the order from a valid PayTR notification and answers OK', function (): void {
    usePaytr();
    cardCheckout($this);
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/bildirim/paytr', paytrNotify($payment, 'success'))->assertOk()->assertSee('OK');
    // PayTR tekrar bildirebilir: yine OK, ikinci işlem yok.
    $this->post('/odeme/bildirim/paytr', paytrNotify($payment, 'success'))->assertOk()->assertSee('OK');

    expect(Order::query()->first()->payment_status)->toBe(PaymentStatus::Paid)
        ->and(Order::query()->first()->statusHistory()->count())->toBe(2);
});

it('accepts installment interest in the PayTR total', function (): void {
    usePaytr();
    cardCheckout($this);
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/bildirim/paytr', paytrNotify($payment, 'success', $payment->amount->amount + 5000))->assertOk();

    expect($payment->fresh()->installment_fee->amount)->toBe(5000)
        ->and(Order::query()->first()->payment_status)->toBe(PaymentStatus::Paid);
});

it('rejects a PayTR notification with a wrong hash', function (): void {
    usePaytr();
    cardCheckout($this);
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/bildirim/paytr', paytrNotify($payment, 'success', hash: 'yanlis'))->assertStatus(400);
    expect(Order::query()->first()->payment_status)->toBe(PaymentStatus::Pending);
});

it('records failed PayTR payments', function (): void {
    usePaytr();
    cardCheckout($this);
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/bildirim/paytr', [...paytrNotify($payment, 'failed'), 'failed_reason_code' => '2', 'failed_reason_msg' => 'Kart reddedildi'])->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($payment->fresh()->failure_code)->toBe('2');
});

it('shows a verifying page on the PayTR return URL', function (): void {
    usePaytr();
    cardCheckout($this);
    $payment = Payment::query()->firstOrFail();
    $url = URL::temporarySignedRoute('payments.paytr.back', now()->addHour(), ['payment' => $payment->uuid, 'result' => 'ok']);

    $this->get($url)->assertOk()->assertSee('doğrulanıyor');
    $this->get(route('payments.paytr.back', ['payment' => $payment->uuid, 'result' => 'ok']))->assertForbidden(); // imzasız
});

// ---------- Ayarlar ----------

it('stores provider secrets encrypted and never shows them back', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManagePaymentSettings::class)
        ->set('data.card_gateway', 'paytr')
        ->set('data.paytr_merchant_id', '123456')
        ->set('data.paytr_merchant_key', 'GIZLI-KEY')
        ->set('data.paytr_merchant_salt', 'GIZLI-SALT')
        ->call('save')->assertHasNoErrors();

    $raw = DB::table('settings')->where('group', 'payment')->where('name', 'paytr_merchant_key')->value('payload');
    expect($raw)->not->toContain('GIZLI-KEY')
        ->and(resolve(PaymentSettings::class)->refresh()->paytr_merchant_key)->toBe('GIZLI-KEY');

    // Form tekrar açıldığında gizli değer gelmez; boş kaydetmek mevcut değeri korur.
    Livewire::test(ManagePaymentSettings::class)
        ->assertSet('data.paytr_merchant_key', null)
        ->call('save')->assertHasNoErrors();

    expect(resolve(PaymentSettings::class)->refresh()->paytr_merchant_key)->toBe('GIZLI-KEY')
        ->and(resolve(PaymentManager::class)->isConfigured('paytr'))->toBeTrue();
});
