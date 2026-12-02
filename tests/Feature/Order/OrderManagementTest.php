<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Order\Actions\AddOrderNoteAction;
use App\Domain\Order\Actions\CancelOrderAction;
use App\Domain\Order\Actions\CreateShipmentAction;
use App\Domain\Order\Actions\MarkOrderDeliveredAction;
use App\Domain\Order\Actions\Returns\ReturnActions;
use App\Domain\Order\Actions\TransitionOrderStatusAction;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Enums\Carrier;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Enums\ReturnReason;
use App\Domain\Order\Enums\ReturnStatus;
use App\Domain\Order\Exceptions\OrderException;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\ReturnRequest;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\User;
use App\Settings\OrderSettings;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
    BankAccount::query()->create(['bank_name' => 'Test', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
    $product = makeProduct(['name' => 'Kuka Test'], ['price' => Money::parse('500,00'), 'stock' => 5]);
    resolve(PublishProductAction::class)->handle($product);
    $this->variant = $product->defaultVariant()->first();
    $this->admin = User::factory()->admin()->create();
});

function orderVia($test, string $method = 'cash_on_delivery', int $qty = 2): TestResponse
{
    keepCartCookie($test, $test->post('/sepet', ['variant_id' => $test->variant->id, 'quantity' => $qty]));
    $test->get('/odeme')->assertOk();
    $id = session('checkout_id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::from($method))->quoteHash();

    return $test->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, 'payment_method' => $method]));
}

/** COD siparişi oluşturup teslim edilmiş hale getirir. */
function deliveredOrder($test): Order
{
    orderVia($test);
    $order = Order::query()->firstOrFail();
    $actor = Actor::admin($test->admin);
    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, $actor);
    resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Yurtici, 'YK123', $actor);
    resolve(MarkOrderDeliveredAction::class)->handle($order->fresh(), $actor);

    return $order->fresh();
}

it('follows the state machine and records history', function (): void {
    orderVia($this);
    $order = Order::query()->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and(OrderStatus::Confirmed->canTransitionTo(OrderStatus::Preparing, 'admin'))->toBeTrue()
        ->and(OrderStatus::Confirmed->canTransitionTo(OrderStatus::Preparing, 'customer'))->toBeFalse()
        ->and(OrderStatus::Delivered->canTransitionTo(OrderStatus::Cancelled, 'admin'))->toBeFalse();

    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, Actor::admin($this->admin));

    expect($order->fresh()->status)->toBe(OrderStatus::Preparing)
        ->and($order->statusHistory()->latest('id')->first()->to_status)->toBe('preparing');
});

it('refuses transitions the state machine does not allow', function (): void {
    orderVia($this);
    $order = Order::query()->firstOrFail();

    expect(fn () => resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Delivered, Actor::admin($this->admin)))
        ->toThrow(OrderException::class);
    expect(fn () => resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, Actor::customer()))
        ->toThrow(OrderException::class);
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
});

it('ships partially and only builds tracking links from https templates', function (): void {
    $settings = resolve(OrderSettings::class);
    $settings->carrier_tracking_url_templates = ['yurtici' => 'https://kargo.example/takip?no={tracking}', 'aras' => 'javascript:alert(1)//{tracking}'];
    $settings->save();

    orderVia($this);
    $order = Order::query()->with('items')->firstOrFail();
    $item = $order->items->first();
    $actor = Actor::admin($this->admin);
    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, $actor);

    $first = resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Yurtici, 'A 1/2', $actor, [$item->id => 1]);
    expect($first->tracking_url)->toBe('https://kargo.example/takip?no=A%201%2F2')
        ->and($order->fresh()->status)->toBe(OrderStatus::Shipped)
        ->and(resolve(CreateShipmentAction::class)->remaining($order->fresh()))->toBe([$item->id => 1]);

    expect(fn () => resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Aras, 'X', $actor, [$item->id => 2]))
        ->toThrow(OrderException::class);

    $second = resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Aras, 'B2', $actor);
    expect($second->tracking_url)->toBeNull()
        ->and(array_sum(resolve(CreateShipmentAction::class)->remaining($order->fresh())))->toBe(0);
});

it('marks cash on delivery as paid on delivery and opens the return window', function (): void {
    $order = deliveredOrder($this);

    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->delivered_at)->not->toBeNull()
        ->and($order->return_window_ends_at->isSameDay(now()->addDays(14)))->toBeTrue();
});

it('lets the customer cancel before preparation and restocks', function (): void {
    $response = orderVia($this, 'bank_transfer');
    $order = Order::query()->firstOrFail();
    expect($this->variant->fresh()->stock_quantity)->toBe(3);

    $this->get($response->headers->get('Location'))->assertOk()->assertSee('Siparişi iptal et');
    $this->post("/siparis/{$order->number}/iptal")->assertRedirect()->assertSessionHas('order_ok');

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->fresh()->cancel_reason)->toBe(CancelReason::CustomerRequest)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatus::Failed)
        ->and($this->variant->fresh()->stock_quantity)->toBe(5);
});

it('does not let the customer cancel once preparation started or without access', function (): void {
    $response = orderVia($this);
    $order = Order::query()->firstOrFail();
    $url = $response->headers->get('Location');
    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, Actor::admin($this->admin));

    $this->get($url)->assertOk()->assertDontSee('Siparişi iptal et');
    $this->post("/siparis/{$order->number}/iptal")->assertForbidden();

    $this->flushSession();
    $this->post("/siparis/{$order->number}/iptal")->assertNotFound();
    expect($order->fresh()->status)->toBe(OrderStatus::Preparing);
});

it('does not restock items that were already shipped when cancelling', function (): void {
    orderVia($this);
    $order = Order::query()->with('items')->firstOrFail();
    $actor = Actor::admin($this->admin);
    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, $actor);
    resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Ptt, 'P1', $actor, [$order->items->first()->id => 1]);

    resolve(CancelOrderAction::class)->handle($order->fresh(), $actor, CancelReason::Undeliverable);

    expect($this->variant->fresh()->stock_quantity)->toBe(4);
});

it('runs the full return flow from the order page', function (): void {
    $order = deliveredOrder($this);
    $item = $order->items()->first();
    $this->get("/siparis/{$order->number}")->assertOk()->assertSee('İade talebi oluştur');

    $this->post("/siparis/{$order->number}/iade", ['items' => [$item->id => 3], 'reason' => 'withdrawal'])->assertSessionHas('order_error');
    $this->post("/siparis/{$order->number}/iade", ['items' => [$item->id => 1], 'reason' => 'withdrawal', 'note' => '<b>vazgeçtim</b>'])->assertSessionHas('order_ok');

    $rma = ReturnRequest::query()->firstOrFail();
    expect($rma->number)->toMatch('/^TSBR-\d{4}-00001$/')->and($rma->status)->toBe(ReturnStatus::Requested)
        ->and($rma->getAttribute('customer_note'))->toBe('vazgeçtim');

    $returns = resolve(ReturnActions::class);
    $returns->approve($rma, 'IADE-77', null);
    $returns->receive($rma, [$rma->items()->first()->id => true]);
    expect($this->variant->fresh()->stock_quantity)->toBe(4);

    $returns->refund($rma, Money::parse('500,00'), Actor::admin($this->admin));
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($order->fresh()->status)->toBe(OrderStatus::Delivered);

    // Kalan ürün de iade edilince sipariş "iade edildi" olur.
    $second = $returns->request($order->fresh(), [$item->id => 1], ReturnReason::Defective, null, Actor::customer());
    $returns->approve($second, null, null);
    $returns->receive($second, []);
    $returns->refund($second, Money::parse('500,00'), Actor::admin($this->admin));

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatus::Refunded)
        ->and($this->variant->fresh()->stock_quantity)->toBe(4); // kusurlu ürün stoğa dönmedi
});

it('refuses withdrawal returns after the window and invalid return steps', function (): void {
    $order = deliveredOrder($this);
    $item = $order->items()->first();
    $returns = resolve(ReturnActions::class);

    $rma = $returns->request($order, [$item->id => 1], ReturnReason::Defective, null, Actor::customer());
    expect(fn () => $returns->refund($rma, Money::parse('1'), Actor::admin($this->admin)))->toThrow(OrderException::class);

    $this->travel(15)->days();
    expect(fn () => $returns->request($order->fresh(), [$item->id => 1], ReturnReason::Withdrawal, null, Actor::customer()))
        ->toThrow(OrderException::class);
});

it('shows shipments and only customer-visible notes on the order page', function (): void {
    $order = deliveredOrder($this);
    resolve(AddOrderNoteAction::class)->handle($order, $this->admin, 'Paketiniz özenle hazırlandı', true);
    resolve(AddOrderNoteAction::class)->handle($order, $this->admin, 'Gizli iç not', false);

    $this->get("/siparis/{$order->number}")->assertOk()
        ->assertSee('YK123')->assertSee('Paketiniz özenle hazırlandı')->assertDontSee('Gizli iç not');
});

it('finds guest orders by number and email with one error message', function (): void {
    orderVia($this);
    $order = Order::query()->firstOrFail();
    $this->flushSession();

    $this->get('/siparis-takip')->assertOk();
    $this->post('/siparis-takip', ['number' => $order->number, 'email' => 'baska@example.com'])
        ->assertSessionHasErrors(['number' => 'Bu bilgilerle eşleşen bir sipariş bulunamadı.']);
    $this->post('/siparis-takip', ['number' => 'TSB-1999-999999', 'email' => $order->email])
        ->assertSessionHasErrors(['number' => 'Bu bilgilerle eşleşen bir sipariş bulunamadı.']);

    $response = $this->post('/siparis-takip', ['number' => strtolower($order->number), 'email' => strtoupper($order->email)]);
    $response->assertRedirectContains('/siparis/'.$order->number.'/goruntule');
    $this->get($response->headers->get('Location'))->assertOk()->assertSee($order->number);
});

it('rate limits the order lookup', function (): void {
    foreach (range(1, 5) as $i) {
        $this->post('/siparis-takip', ['number' => 'TSB-2026-00000'.$i, 'email' => 'x@example.com']);
    }
    $this->post('/siparis-takip', ['number' => 'TSB-2026-000009', 'email' => 'x@example.com'])->assertTooManyRequests();
});

it('limits order admin pages and printouts to order staff', function (): void {
    orderVia($this);
    $order = Order::query()->firstOrFail();
    $support = User::factory()->support()->create();
    $editor = User::factory()->editor()->create();

    $this->actingAs($support)->get("/yonetim/siparisler/{$order->id}")->assertOk()->assertSee('Hazırlamaya başla');
    $this->actingAs($support)->get('/yonetim/iadeler')->assertOk();
    $this->actingAs($support)->get("/yonetim/siparisler/{$order->id}/yazdir/packing-slip")->assertOk()->assertSee('Paketleme fişi')->assertSee('Kuka Test');
    $this->actingAs($support)->get("/yonetim/siparisler/{$order->id}/yazdir/summary")->assertOk()->assertSee('resmî fatura değildir');
    $this->actingAs($support)->get('/yonetim/ayarlar/siparis')->assertOk();

    $this->actingAs($editor)->get("/yonetim/siparisler/{$order->id}/yazdir/summary")->assertForbidden();
    $this->actingAs($editor)->get('/yonetim/iadeler')->assertForbidden();
});

it('runs order actions from the panel', function (): void {
    orderVia($this);
    $order = Order::query()->with('items')->firstOrFail();
    $item = $order->items->first();
    $this->actingAs(User::factory()->support()->create());

    Livewire\Livewire::test(ViewOrder::class, ['record' => $order->id])
        ->assertActionHidden('deliver')
        ->callAction('prepare')
        ->callAction('ship', ['carrier' => 'mng', 'tracking' => 'MNG55', 'qty' => [$item->id => 2]])
        ->assertHasNoActionErrors()
        ->callAction('note', ['body' => 'Hediye notu eklendi', 'visible' => true])
        ->callAction('deliver');

    expect($order->fresh()->status)->toBe(OrderStatus::Delivered)
        ->and($order->shipments()->first()->tracking_number)->toBe('MNG55')
        ->and($order->notes()->first()->is_customer_visible)->toBeTrue();

    Livewire\Livewire::test(ListOrders::class, ['activeTab' => 'closed'])
        ->assertCanSeeTableRecords([$order]);
    Livewire\Livewire::test(ListOrders::class, ['activeTab' => 'todo'])
        ->assertCanNotSeeTableRecords([$order]);
});

it('cancels from the panel with a reason', function (): void {
    orderVia($this, 'bank_transfer');
    $order = Order::query()->firstOrFail();
    $this->actingAs($this->admin);

    Livewire\Livewire::test(ViewOrder::class, ['record' => $order->id])
        ->callAction('cancel', ['reason' => 'out_of_stock', 'note' => 'Tedarik yok']);

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)->and($this->variant->fresh()->stock_quantity)->toBe(5);
});
