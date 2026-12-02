<?php

declare(strict_types=1);

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Checkout\Actions\PlaceOrderAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Order\Actions\ReleaseExpiredReservationsAction;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\ShippingQuoter;
use App\Settings\CommerceSettings;
use Database\Seeders\CheckoutSeeder;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed(CheckoutSeeder::class);
    $this->product = makeProduct(['name' => 'Kehribar Test'], ['price' => Money::parse('1.000,00'), 'stock' => 3]);
    resolve(PublishProductAction::class)->handle($this->product);
    $this->variant = $this->product->defaultVariant()->first();
    BankAccount::query()->create(['bank_name' => 'Test', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
});

/** Sepete ekler ve ödeme sayfasını açar; checkout id + quote döndürür. */
function addAndOpenCheckout($test, int $qty = 1, string $payment = 'bank_transfer'): array
{
    keepCartCookie($test, $test->post('/sepet', ['variant_id' => $test->variant->id, 'quantity' => $qty])->assertRedirect('/sepet'));
    $test->get('/odeme')->assertOk();
    $id = session('checkout_id');
    $session = CheckoutSession::query()->findOrFail($id);
    $quote = resolve(CheckoutService::class)
        ->quote($session->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::from($payment))->quoteHash();

    return [$id, $quote];
}

function placeOrder($test, array $overrides = []): TestResponse
{
    [$id, $quote] = addAndOpenCheckout($test);

    return $test->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, ...$overrides]));
}

it('adds to the cart and shows it with totals', function (): void {
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id, 'quantity' => 2])->assertRedirect('/sepet'));

    $this->get('/sepet')->assertOk()->assertSee('Kehribar Test')->assertSee('₺2.000,00', false);
});

it('stores only a hash of the cart token', function (): void {
    $response = $this->post('/sepet', ['variant_id' => $this->variant->id]);
    $cookie = collect($response->headers->getCookies())->first(fn ($c): bool => $c->getName() === 'cart_token');

    expect($cookie)->not->toBeNull()->and($cookie->isHttpOnly())->toBeTrue();
    expect(Cart::query()->first()->getAttribute('token_hash'))->toHaveLength(64);
});

it('refuses more than the stock and unpublished products', function (): void {
    $this->post('/sepet', ['variant_id' => $this->variant->id, 'quantity' => 4])->assertSessionHas('cart_error');

    $draft = makeProduct();
    $this->post('/sepet', ['variant_id' => $draft->defaultVariant->id])->assertSessionHas('cart_error', 'Bu ürün şu anda satışta değil.');
});

it("cannot touch another visitor's cart line", function (): void {
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));
    $foreignCart = new Cart;
    $foreignCart->forceFill(['token_hash' => str_repeat('a', 64), 'currency' => 'TRY', 'last_activity_at' => now()])->save();
    $foreignItem = $foreignCart->items()->create(['product_variant_id' => $this->variant->id, 'quantity' => 1, 'unit_price_seen' => 1]);

    $this->delete("/sepet/{$foreignItem->id}")->assertNotFound();
    expect($foreignItem->fresh())->not->toBeNull();
});

it('places an order end to end', function (): void {
    $response = placeOrder($this);

    $order = Order::query()->with(['items', 'agreements', 'shippingAddress', 'billingAddress', 'reservations'])->firstOrFail();
    $response->assertRedirectContains('/siparis/'.$order->number);

    expect($order->number)->toMatch('/^TSB-\d{4}-000001$/')
        ->and($order->status)->toBe(OrderStatus::PendingPayment)
        ->and($order->payment_status)->toBe(PaymentStatus::AwaitingTransfer)
        ->and($order->subtotal->amount)->toBe(100000)
        ->and($order->shipping_total->amount)->toBe(7990)        // 1.500 ₺ altı → ücretli
        ->and($order->grand_total->amount)->toBe(107990)
        ->and($order->vat_breakdown[0]['rate'])->toBe(20)
        ->and($order->phone)->toBe('+905321234567')
        ->and($order->items->first()->name)->toBe('Kehribar Test')
        ->and($order->shippingAddress->province_name)->toBe('İstanbul')
        ->and($order->agreements)->toHaveCount(2)
        ->and($order->agreements->every(fn ($a) => $a->isIntact()))->toBeTrue()
        ->and($order->agreements->first()->content_html)->toContain('Kehribar Test')
        ->and($order->reservations->first()->status)->toBe('active')
        ->and($this->variant->fresh()->stock_quantity)->toBe(2)
        ->and(Cart::query()->first()->status->value)->toBe('converted');

    // Gizli bağlantı ile sipariş sayfası
    $this->get($response->headers->get('Location'))->assertOk()->assertSee($order->number)->assertSee('Siparişiniz alındı');
});

it('does not create a second order for the same checkout', function (): void {
    [$id, $quote] = addAndOpenCheckout($this);
    $payload = checkoutPayload(['checkout' => $id, 'quote' => $quote]);

    $this->post('/odeme', $payload);
    $result = resolve(PlaceOrderAction::class)->handle($id, $quote);

    expect(Order::query()->count())->toBe(1)->and($result['access_token'])->toBeNull();
});

it('stops when the price changed after the customer saw it', function (): void {
    [$id, $quote] = addAndOpenCheckout($this);
    resolve(UpdateVariantPricingAction::class)->handle($this->variant->fresh(), Money::parse('1.200,00'));

    $this->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote]))
        ->assertSessionHas('checkout_error', fn ($m): bool => str_contains($m, 'değişti'));

    expect(Order::query()->count())->toBe(0)->and($this->variant->fresh()->stock_quantity)->toBe(3);
});

it('stops when the stock is gone by the time the order is placed', function (): void {
    [$id, $quote] = addAndOpenCheckout($this, 3);
    resolve(RecordStockMovementAction::class)->handle($this->variant->fresh(), -2, StockMovementType::Sale);

    $this->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote]))->assertSessionHas('checkout_error');
    expect(Order::query()->count())->toBe(0);
});

it('gives free shipping over the threshold and charges gift wrap', function (): void {
    [$id] = addAndOpenCheckout($this, 2); // 2.000 ₺
    $cart = CheckoutSession::query()->findOrFail($id)->cart;
    $totals = resolve(CheckoutService::class)->quote($cart, checkoutPayload()['shipping_method_id'], 34, giftWrap: true);

    expect($totals->shippingTotal->isZero())->toBeTrue()
        ->and($totals->giftWrapTotal->amount)->toBe(4900)
        ->and($totals->grandTotal->amount)->toBe(204900);
});

it('prices the express method by province', function (): void {
    $express = ShippingMethod::query()->where('calculator', 'region')->firstOrFail();
    $quoter = resolve(ShippingQuoter::class);

    expect($quoter->quote($express, Money::parse('100'), 0, 34)->amount->amount)->toBe(9990)
        ->and($quoter->quote($express, Money::parse('100'), 0, 25)->amount->amount)->toBe(14990);
});

it('validates the checkout form', function (array $override, string $field): void {
    placeOrder($this, $override)->assertSessionHasErrors($field);
    expect(Order::query()->count())->toBe(0);
})->with([
    'missing consent' => [['accept_distance_sales' => null], 'accept_distance_sales'],
    'bad phone' => [['phone' => '123'], 'phone'],
    'bad TCKN' => [['shipping' => ['identity_number' => '12345678901']], 'shipping.identity_number'],
    'corporate needs tax info' => [['shipping' => ['billing_type' => 'corporate']], 'shipping.company_name'],
    'bad VKN' => [['shipping' => ['billing_type' => 'corporate', 'company_name' => 'X Ltd', 'tax_office' => 'Kadıköy', 'tax_number' => '1111111111']], 'shipping.tax_number'],
    'unknown province' => [['shipping' => ['province_id' => 99]], 'shipping.province_id'],
]);

it('keeps order pages private without the secret link', function (): void {
    placeOrder($this);
    $order = Order::query()->firstOrFail();

    $this->flushSession();
    $this->get('/siparis/'.$order->number)->assertNotFound();
    $this->get('/siparis/'.$order->number.'?t=yanlis')->assertNotFound();
});

it('releases stock when the payment window expires', function (): void {
    placeOrder($this);
    $this->travel(49)->hours(); // havale: 48 saat ayrılır

    expect(resolve(ReleaseExpiredReservationsAction::class)->handle())->toBe(1);

    $order = Order::query()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and($this->variant->fresh()->stock_quantity)->toBe(3)
        ->and($order->reservations()->first()->status)->toBe('released')
        ->and(resolve(ReleaseExpiredReservationsAction::class)->handle())->toBe(0);
});

it('blocks guest checkout when disabled', function (): void {
    $settings = resolve(CommerceSettings::class);
    $settings->guest_checkout = false;
    $settings->save();

    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));
    // Faz 9: misafir ödeme kapalıysa giriş sayfasına yönlendirilir.
    $this->get('/odeme')->assertRedirect('/giris');
});

it('never trusts prices from the client', function (): void {
    [$id] = addAndOpenCheckout($this);

    $this->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => str_repeat('0', 64), 'grand_total' => 1]))
        ->assertSessionHas('checkout_error');
    expect(Order::query()->count())->toBe(0);
});
