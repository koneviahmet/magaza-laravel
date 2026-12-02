<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Order\Actions\ReleaseExpiredReservationsAction;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Actions\ConfirmBankTransferAction;
use App\Domain\Payment\Actions\RefundPaymentAction;
use App\Domain\Payment\Drivers\FakeCardGateway;
use App\Domain\Payment\Drivers\Iyzico\IyzicoGateway;
use App\Domain\Payment\Drivers\PayTR\PayTRGateway;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentCallback;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\PaymentManager;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\User;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeIyzicoClient;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
    BankAccount::query()->create(['bank_name' => 'Test', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
    $product = makeProduct(['name' => 'Oltu Test'], ['price' => Money::parse('1.000,00'), 'stock' => 3]);
    resolve(PublishProductAction::class)->handle($product);
    $this->variant = $product->defaultVariant()->first();
});

function checkoutWith($test, string $method, int $shippingIndex = 0): TestResponse
{
    keepCartCookie($test, $test->post('/sepet', ['variant_id' => $test->variant->id]));
    $test->get('/odeme')->assertOk();
    $id = session('checkout_id');
    $shippingId = ShippingMethod::query()->orderBy('sort_order')->skip($shippingIndex)->value('id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, $shippingId, 34, false, PaymentMethod::from($method))->quoteHash();

    return $test->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, 'payment_method' => $method, 'shipping_method_id' => $shippingId]));
}

function fakeCallback(Payment $payment, string $status, ?int $amount = null, ?string $signature = null): array
{
    $amount ??= $payment->amount->amount;

    return [
        'reference' => $payment->reference,
        'status' => $status,
        'amount' => $amount,
        'signature' => $signature ?? FakeCardGateway::sign($payment->reference, $status, $amount),
    ];
}

it('sends card payments to the hosted payment page', function (): void {
    $response = checkoutWith($this, 'card');

    $payment = Payment::query()->firstOrFail();
    expect($response->headers->get('Location'))->toContain('/odeme/test/'.$payment->uuid)
        ->and($payment->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($payment->reference)->toMatch('/^TSB\d{10}P1$/')
        ->and($payment->is_test)->toBeTrue();

    $this->get($response->headers->get('Location'))->assertOk()->assertSee('test ödeme sayfası', false);
});

it('confirms the order after a valid successful callback', function (): void {
    checkoutWith($this, 'card');
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/donus/fake', fakeCallback($payment, 'success'))->assertRedirectContains('/goruntule');

    $order = Order::query()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->reservations()->first()->status)->toBe('committed')
        ->and($payment->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded)
        ->and($payment->fresh()->card_last_four)->toBe('0008');

    // Onaylanan sipariş rezervasyon süresi dolsa da iptal edilmez.
    $this->travel(2)->hours();
    expect(resolve(ReleaseExpiredReservationsAction::class)->handle())->toBe(0);
});

it('ignores a repeated notification', function (): void {
    checkoutWith($this, 'card');
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/donus/fake', fakeCallback($payment, 'success'));
    $this->post('/odeme/bildirim/fake', fakeCallback($payment, 'success'))->assertOk();

    expect(PaymentCallback::query()->count())->toBe(1)
        ->and(Order::query()->first()->statusHistory()->count())->toBe(2);
});

it('rejects a tampered signature and changes nothing', function (): void {
    checkoutWith($this, 'card');
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/donus/fake', fakeCallback($payment, 'success', signature: str_repeat('0', 64)))->assertStatus(400);
    $this->post('/odeme/bildirim/fake', fakeCallback($payment, 'success', 1, FakeCardGateway::sign('baska', 'success', 1)))->assertStatus(400);

    expect(Order::query()->first()->payment_status)->toBe(PaymentStatus::Pending)
        ->and($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

it('puts a payment with a different amount under review', function (): void {
    checkoutWith($this, 'card');
    $payment = Payment::query()->firstOrFail();

    $this->post('/odeme/donus/fake', fakeCallback($payment, 'success', 100));

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::NeedsReview)
        ->and(Order::query()->first()->status)->toBe(OrderStatus::PendingPayment)
        ->and(Order::query()->first()->payment_status)->toBe(PaymentStatus::NeedsReview);
});

it('lets the customer retry after a declined card', function (): void {
    checkoutWith($this, 'card');
    $first = Payment::query()->firstOrFail();
    $this->post('/odeme/donus/fake', fakeCallback($first, 'failure'));

    $order = Order::query()->firstOrFail();
    expect($first->fresh()->status)->toBe(PaymentAttemptStatus::Failed)->and($order->status)->toBe(OrderStatus::PendingPayment);

    $token = session("order_access.{$order->number}");
    $this->post("/siparis/{$order->number}/ode", ['t' => $token])->assertRedirectContains('/odeme/test/');

    $second = Payment::query()->latest('id')->firstOrFail();
    expect($second->reference)->toEndWith('P2');
    $this->post('/odeme/donus/fake', fakeCallback($second, 'success'));
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('refuses a second successful payment for the same order', function (): void {
    checkoutWith($this, 'card');
    $order = Order::query()->firstOrFail();
    $first = Payment::query()->firstOrFail();
    $this->post("/siparis/{$order->number}/ode", ['t' => session("order_access.{$order->number}")]);
    $second = Payment::query()->latest('id')->firstOrFail();

    $this->post('/odeme/donus/fake', fakeCallback($second, 'success'));
    // Eski (superseded) deneme de sağlayıcıda başarılı oldu:
    Payment::query()->whereKey($first->id)->update(['status' => 'pending']);
    $this->post('/odeme/donus/fake', fakeCallback($first, 'success'));

    expect($first->fresh()->status)->toBe(PaymentAttemptStatus::NeedsReview)
        ->and($first->fresh()->failure_code)->toBe('duplicate_payment')
        ->and(Payment::query()->where('status', 'succeeded')->count())->toBe(1);
});

it('places cash on delivery orders as confirmed with a fee', function (): void {
    checkoutWith($this, 'cash_on_delivery');

    $order = Order::query()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->payment_status)->toBe(PaymentStatus::CodPending)
        ->and($order->payment_fee_total->amount)->toBe(2990)
        ->and($order->grand_total->amount)->toBe(100000 + 7990 + 2990)
        ->and($order->reservations()->first()->status)->toBe('committed');

    $this->travel(3)->days();
    expect(resolve(ReleaseExpiredReservationsAction::class)->handle())->toBe(0)
        ->and($this->variant->fresh()->stock_quantity)->toBe(2);
});

it('hides cash on delivery for carriers without it and above the limit', function (): void {
    $manager = resolve(PaymentManager::class);
    $express = ShippingMethod::query()->where('supports_cod', false)->firstOrFail();

    expect($manager->availableMethods(Money::parse('500'), $express))->not->toContain(PaymentMethod::CashOnDelivery)
        ->and($manager->availableMethods(Money::parse('20.000,00'), null))->not->toContain(PaymentMethod::CashOnDelivery)
        ->and($manager->availableMethods(Money::parse('500'), null))->toContain(PaymentMethod::CashOnDelivery);

    checkoutWith($this, 'cash_on_delivery', 1)->assertSessionHas('checkout_error');
});

it('confirms bank transfers only with the exact amount', function (): void {
    checkoutWith($this, 'bank_transfer');
    $order = Order::query()->firstOrFail();
    $admin = User::factory()->admin()->create();

    expect(fn () => resolve(ConfirmBankTransferAction::class)->handle($order, 100, $admin))->toThrow(PaymentException::class);

    resolve(ConfirmBankTransferAction::class)->handle($order, $order->grand_total->amount, $admin);

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
    $this->assertDatabaseHas('activity_log', ['description' => 'Havale onaylandı']);
});

it('shows bank details on the order page', function (): void {
    $response = checkoutWith($this, 'bank_transfer');

    $this->get($response->headers->get('Location'))->assertOk()
        ->assertSee('TR33 0006 1005 1978 6457 8413 26')
        ->assertSee('Havale bekleniyor');
});

it('never registers the test gateway in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    expect((new PaymentManager)->has('fake'))->toBeFalse();
});

it('validates IBANs', function (): void {
    expect(BankAccount::isValidIban('TR33 0006 1005 1978 6457 8413 26'))->toBeTrue()
        ->and(BankAccount::isValidIban('TR330006100519786457841327'))->toBeFalse()
        ->and(BankAccount::isValidIban('DE89370400440532013000'))->toBeFalse();
});

it('restricts payment management to permitted staff', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get('/yonetim/ayarlar/odeme')->assertOk();
    $this->actingAs(User::factory()->admin()->create())->get('/yonetim/banka-hesaplari')->assertOk();
    $this->actingAs(User::factory()->support()->create())->get('/yonetim/banka-hesaplari')->assertForbidden();
});

function paidCardOrder($test): Order
{
    checkoutWith($test, 'card');
    $payment = Payment::query()->latest('id')->firstOrFail();
    $test->post('/odeme/donus/fake', fakeCallback($payment, 'success'));

    return Order::query()->latest('id')->firstOrFail();
}

it('refunds card payments through the provider, partially then fully, never above the paid amount', function (): void {
    $order = paidCardOrder($this);
    $payment = Payment::query()->firstOrFail();
    $refunds = resolve(RefundPaymentAction::class);
    $paid = $payment->paid_amount ?? $payment->amount;

    expect($refunds->refundable($order)?->amount)->toBe($paid->amount);

    $first = $refunds->handle($order, Money::parse('100,00'), 'Kısmi');
    expect($first->status)->toBe('succeeded')->and($first->type)->toBe('partial')
        ->and($refunds->refundable($order)?->amount)->toBe($paid->amount - 10_000)
        ->and($payment->transactions()->where('type', 'refund')->where('status', 'success')->count())->toBe(1);

    expect(fn () => $refunds->handle($order, $paid, 'Fazla'))->toThrow(PaymentException::class, 'aşamaz');

    $refunds->handle($order, $refunds->refundable($order), 'Kalan');
    expect($refunds->refundable($order))->toBeNull()
        ->and($payment->fresh()->getRawOriginal('refunded_amount'))->toBe($paid->amount);
});

it('records a rejected provider refund without changing the refunded amount', function (): void {
    $order = paidCardOrder($this);

    expect(fn () => resolve(RefundPaymentAction::class)->handle($order, Money::parse('13,13'), 'Ret'))
        ->toThrow(PaymentException::class, 'Sahte sağlayıcı reddi');

    expect(Refund::query()->sole()->status)->toBe('failed')
        ->and((int) Payment::query()->firstOrFail()->getRawOriginal('refunded_amount'))->toBe(0);
});

it('blocks a second refund while one is pending and refuses non-card orders', function (): void {
    $order = paidCardOrder($this);
    Refund::query()->forceCreate(['payment_id' => Payment::query()->value('id'), 'order_id' => $order->id, 'amount' => Money::parse('1,00'), 'type' => 'partial', 'status' => 'pending', 'reason' => 'x']);

    expect(fn () => resolve(RefundPaymentAction::class)->handle($order, Money::parse('1,00'), 'İkinci'))
        ->toThrow(PaymentException::class, 'işlemde olan');

    checkoutWith($this, 'bank_transfer');
    $transfer = Order::query()->latest('id')->firstOrFail();
    expect(resolve(RefundPaymentAction::class)->refundable($transfer))->toBeNull();
});

it('builds the PayTR refund request exactly as documented', function (): void {
    Http::fake([PayTRGateway::REFUND_URL => Http::sequence()
        ->push(['status' => 'success', 'is_test' => 1, 'merchant_oid' => 'TSB1P1', 'return_amount' => '11.97', 'reference_no' => 'R1'])
        ->push(['status' => 'error', 'err_no' => '006', 'err_msg' => 'Toplam iade tutarı odeme tutarindan fazla olamaz'])]);
    $gateway = new PayTRGateway('123456', 'anahtar', 'tuz', true, 1);
    $payment = new Payment;
    $payment->forceFill(['reference' => 'TSB1P1']);

    $result = $gateway->refund($payment, Money::of(1197), 'R1');

    expect($result->succeeded)->toBeTrue()->and($result->providerRefundId)->toBe('R1');
    Http::assertSent(fn ($r): bool => $r->url() === 'https://www.paytr.com/odeme/iade'
        && $r['return_amount'] === '11.97' && $r['merchant_oid'] === 'TSB1P1'
        && $r['paytr_token'] === base64_encode(hash_hmac('sha256', '123456TSB1P111.97tuz', 'anahtar', true)));

    $failed = $gateway->refund($payment, Money::of(1197), 'R2');
    expect($failed->succeeded)->toBeFalse()->and($failed->error)->toBe('006 Toplam iade tutarı odeme tutarindan fazla olamaz');
});

it('refunds iyzico payments by payment id and amount', function (): void {
    $client = new FakeIyzicoClient;
    $gateway = new IyzicoGateway($client, true);
    $payment = new Payment;
    $payment->forceFill(['provider_payment_id' => '22416035']);

    expect($gateway->refund($payment, Money::parse('250,50'), 'R9')->succeeded)->toBeTrue()
        ->and($client->refunds[0])->toMatchArray(['paymentId' => '22416035', 'price' => '250.50', 'conversationId' => 'R9']);

    $client->refundError = 'İade tutarı fazla';
    expect($gateway->refund($payment, Money::parse('1,00'), 'R10')->error)->toBe('5115 İade tutarı fazla');
});

it('lets finance staff refund from the order page and the return request', function (): void {
    $order = paidCardOrder($this);
    $this->actingAs(User::factory()->admin()->create());

    Livewire\Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('providerRefund', data: ['amount' => '50,00', 'reason' => 'Müşteri isteği'])
        ->assertHasNoActionErrors();

    expect(Refund::query()->where('status', 'succeeded')->sum('amount'))->toEqual(5_000);
});
