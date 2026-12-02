<?php

declare(strict_types=1);

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Actions\AbandonedCartActions;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\StockAlert;
use App\Domain\Notification\Notifications\AbandonedCartReminder;
use App\Domain\Notification\Notifications\AdminAlert;
use App\Domain\Notification\Notifications\BackInStock;
use App\Domain\Notification\Notifications\ConfirmStockAlert;
use App\Domain\Notification\Notifications\OrderCancelled;
use App\Domain\Notification\Notifications\OrderConfirmation;
use App\Domain\Notification\Notifications\OrderShipped;
use App\Domain\Notification\Notifications\PaymentReceived;
use App\Domain\Notification\Notifications\ReturnUpdated;
use App\Domain\Notification\Sms\NetgsmProvider;
use App\Domain\Notification\Sms\SmsChannel;
use App\Domain\Notification\Sms\SmsException;
use App\Domain\Notification\Sms\SmsProvider;
use App\Domain\Order\Actions\CancelOrderAction;
use App\Domain\Order\Actions\CreateShipmentAction;
use App\Domain\Order\Actions\MarkOrderDeliveredAction;
use App\Domain\Order\Actions\Returns\ReturnActions;
use App\Domain\Order\Actions\TransitionOrderStatusAction;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Enums\Carrier;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\ReturnReason;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Actions\ConfirmBankTransferAction;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Clusters\Settings\Pages\ManageNotificationSettings;
use App\Models\User;
use App\Settings\MailSettings;
use App\Settings\NotificationSettings;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
    BankAccount::query()->create(['bank_name' => 'Ziraat', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
    $this->product = makeProduct(['name' => 'Kehribar | Özel *Seri*'], ['price' => Money::parse('400,00'), 'stock' => 10]);
    resolve(PublishProductAction::class)->handle($this->product);
    $this->variant = $this->product->defaultVariant()->first();
    $this->admin = User::factory()->admin()->create();
});

function notifySettings(array $values): void
{
    $s = resolve(NotificationSettings::class);
    foreach ($values as $k => $v) {
        $s->{$k} = $v;
    }
    $s->save();
}

function orderWith($test, string $method = 'bank_transfer', string $email = 'musteri@example.com'): Order
{
    keepCartCookie($test, $test->post('/sepet', ['variant_id' => $test->variant->id]));
    $test->get('/odeme');
    $id = session('checkout_id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::from($method))->quoteHash();
    $test->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, 'payment_method' => $method, 'email' => $email]));

    return Order::query()->latest('id')->firstOrFail();
}

it('confirms bank transfer orders with bank details and alerts the team', function (): void {
    $mail = resolve(MailSettings::class);
    $mail->admin_notification_emails = ['ekip@example.com'];
    $mail->save();
    Notification::fake();

    $order = orderWith($this);

    Notification::assertSentOnDemand(OrderConfirmation::class, function (OrderConfirmation $n, array $channels, AnonymousNotifiable $to) use ($order): bool {
        $html = (string) $n->toMail($to)->render();

        return $to->routes['mail'] === 'musteri@example.com' && $channels === ['mail']
            && str_contains($html, $order->number) && str_contains($html, 'TR33 0006 1005 1978 6457 8413 26')
            && str_contains($html, 'Kehribar \| Özel \*Seri\*') === false && str_contains($html, 'Özel');
    });
    Notification::assertSentOnDemand(AdminAlert::class, fn (AdminAlert $n, array $c, AnonymousNotifiable $to): bool => $to->routes['mail'] === ['ekip@example.com']);
    Notification::assertSentTo($this->admin, DatabaseNotification::class);
});

it('sends card confirmations only after payment and stays quiet for unpaid attempts', function (): void {
    Notification::fake();

    $order = orderWith($this, 'card');
    Notification::assertSentOnDemandTimes(OrderConfirmation::class, 0);

    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Confirmed, new Actor('gateway'));
    Notification::assertSentOnDemand(OrderConfirmation::class);

    $other = orderWith($this, 'card', 'vazgecen@example.com');
    resolve(CancelOrderAction::class)->handle($other, Actor::system(), CancelReason::PaymentTimeout);
    Notification::assertSentOnDemandTimes(OrderCancelled::class, 0);
});

it('follows the order lifecycle with payment, shipping and cancellation emails', function (): void {
    Notification::fake();
    $order = orderWith($this);

    resolve(ConfirmBankTransferAction::class)->handle($order, $order->grand_total->amount, $this->admin);
    Notification::assertSentOnDemand(PaymentReceived::class);

    resolve(TransitionOrderStatusAction::class)->handle($order->fresh(), OrderStatus::Preparing, Actor::admin($this->admin));
    resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Yurtici, 'YK-777', Actor::admin($this->admin));
    Notification::assertSentOnDemand(OrderShipped::class, fn (OrderShipped $n, array $c, $to): bool => str_contains((string) $n->toMail($to)->render(), 'YK-777') && $c === ['mail']);

    $second = orderWith($this, 'bank_transfer', 'iptal@example.com');
    resolve(CancelOrderAction::class)->handle($second, Actor::admin($this->admin), CancelReason::OutOfStock);
    Notification::assertSentOnDemand(OrderCancelled::class, fn ($n, $c, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'iptal@example.com');
});

it('respects disabled notifications but never disables the order confirmation', function (): void {
    notifySettings(['disabled_codes' => ['order.shipped', 'order.placed']]);
    Notification::fake();

    $order = orderWith($this);
    Notification::assertSentOnDemand(OrderConfirmation::class); // zorunlu

    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Confirmed, Actor::admin($this->admin));
    resolve(TransitionOrderStatusAction::class)->handle($order->fresh(), OrderStatus::Preparing, Actor::admin($this->admin));
    resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Aras, 'A1', Actor::admin($this->admin));

    Notification::assertSentOnDemandTimes(OrderShipped::class, 0); // kapatıldı
});

it('sends shipping sms through the configured provider and logs masked recipients', function (): void {
    notifySettings(['sms_driver' => 'log', 'sms_codes' => ['order.shipped']]);
    $order = orderWith($this, 'cash_on_delivery');

    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, Actor::admin($this->admin));
    resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Mng, 'MNG1', Actor::admin($this->admin));

    $logs = NotificationLog::query()->where('code', 'order.shipped')->get();
    expect($logs->pluck('channel')->sort()->values()->all())->toBe(['mail', 'sms'])
        ->and($logs->every(fn ($l): bool => $l->status === 'sent'))->toBeTrue()
        ->and($logs->firstWhere('channel', 'sms')->recipient_masked)->toBe('*** *** ** 67')
        ->and($logs->firstWhere('channel', 'mail')->recipient_masked)->toBe('m***@e***.com')
        ->and(NotificationLog::query()->where('recipient_masked', 'like', '%musteri%')->exists())->toBeFalse();
});

it('talks to Netgsm as documented and reports its errors', function (): void {
    Http::fake([NetgsmProvider::URL => Http::sequence()
        ->push(['code' => '00', 'jobid' => '17377215342605050417149344', 'description' => 'queued'])
        ->push(['code' => '40', 'jobid' => null, 'description' => 'error'])]);
    $provider = new NetgsmProvider('8501234567', 'gizli', 'TESBIH');

    expect($provider->send('+905321234567', 'Merhaba'))->toBe('17377215342605050417149344');
    Http::assertSent(fn ($r): bool => $r->url() === NetgsmProvider::URL && $r->method() === 'POST'
        && $r->hasHeader('Authorization', 'Basic '.base64_encode('8501234567:gizli'))
        && $r['msgheader'] === 'TESBIH' && $r['messages'] === [['msg' => 'Merhaba', 'no' => '5321234567']]
        && $r['encoding'] === 'TR' && $r['iysfilter'] === '0');

    expect(fn (): string => $provider->send('+905321234567', 'x'))->toThrow(SmsException::class, 'Gönderici adı');
    expect(fn (): string => $provider->send('+902121234567', 'x'))->toThrow(SmsException::class, 'Geçersiz');

    notifySettings(['sms_driver' => 'netgsm']);
    expect(fn (): SmsProvider => SmsChannel::provider())->toThrow(SmsException::class, 'eksik');
});

it('notifies about returns', function (): void {
    Notification::fake();
    $order = orderWith($this, 'cash_on_delivery');
    resolve(TransitionOrderStatusAction::class)->handle($order, OrderStatus::Preparing, Actor::admin($this->admin));
    resolve(CreateShipmentAction::class)->handle($order->fresh(), Carrier::Ptt, 'P1', Actor::admin($this->admin));
    resolve(MarkOrderDeliveredAction::class)->handle($order->fresh(), Actor::admin($this->admin));

    $rma = resolve(ReturnActions::class)->request($order->fresh(), [$order->items()->first()->id => 1], ReturnReason::Defective, null, Actor::customer());
    resolve(ReturnActions::class)->approve($rma, 'IADE55', null);

    Notification::assertSentOnDemandTimes(ReturnUpdated::class, 2);
    Notification::assertSentOnDemand(ReturnUpdated::class, fn (ReturnUpdated $n, $c, $to): bool => $n->rma->status->value === 'approved' && str_contains((string) $n->toMail($to)->render(), 'IADE55'));
});

it('alerts back in stock once and only for confirmed requests', function (): void {
    Notification::fake();
    resolve(RecordStockMovementAction::class)->handle($this->variant->fresh(), -10, StockMovementType::Sale);
    $this->get('/urun/'.$this->product->slug)->assertSee('Stoğa girince haber verelim');

    $this->post('/stok-bildirimi', ['variant_id' => $this->variant->id, 'email' => 'Bekleyen@Example.com'])->assertSessionHas('stock_alert_ok');
    $this->post('/stok-bildirimi', ['variant_id' => $this->variant->id, 'email' => 'onaysiz@example.com']);
    $alert = StockAlert::query()->where('email', 'bekleyen@example.com')->sole();
    Notification::assertSentTo($alert, ConfirmStockAlert::class);

    $this->get(URL::temporarySignedRoute('store.stock-alert.confirm', now()->addHour(), ['alert' => $alert->id]))->assertOk();

    $member = Customer::factory()->create(['email' => 'uye@example.com']);
    $this->actingAs($member, 'customer')->post('/stok-bildirimi', ['variant_id' => $this->variant->id, 'email' => 'uye@example.com']);

    resolve(RecordStockMovementAction::class)->handle($this->variant->fresh(), 5, StockMovementType::Restock);
    resolve(RecordStockMovementAction::class)->handle($this->variant->fresh(), -5, StockMovementType::Sale);
    resolve(RecordStockMovementAction::class)->handle($this->variant->fresh(), 5, StockMovementType::Restock);

    Notification::assertSentToTimes(StockAlert::query()->where('email', 'bekleyen@example.com')->sole(), BackInStock::class, 1);
    Notification::assertSentToTimes(StockAlert::query()->where('email', 'uye@example.com')->sole(), BackInStock::class, 1);
    Notification::assertNotSentTo(StockAlert::query()->where('email', 'onaysiz@example.com')->sole(), BackInStock::class);
});

it('reminds about abandoned carts only with marketing consent and restores them', function (): void {
    Notification::fake();
    $optedIn = Customer::factory()->create(['email' => 'izinli@example.com']);
    $optedIn->forceFill(['marketing_opt_in_at' => now()])->save();
    $noConsent = Customer::factory()->create();

    $make = function (?Customer $c): Cart {
        $cart = new Cart;
        $cart->forceFill(['token_hash' => bin2hex(random_bytes(32)), 'currency' => 'TRY', 'customer_id' => $c?->id, 'last_activity_at' => now()->subHours(5)])->save();
        $cart->items()->create(['product_variant_id' => $this->variant->id, 'quantity' => 1, 'unit_price_seen' => 1]);

        return $cart;
    };
    $cart = $make($optedIn);
    $make($noConsent);

    expect(resolve(AbandonedCartActions::class)->sendDue())->toBe(0); // kapalı
    notifySettings(['abandoned_cart_enabled' => true, 'abandoned_cart_delay_hours' => 3]);
    expect(resolve(AbandonedCartActions::class)->sendDue())->toBe(1)
        ->and(resolve(AbandonedCartActions::class)->sendDue())->toBe(0);
    Notification::assertSentOnDemand(AbandonedCartReminder::class, fn ($n, $c, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'izinli@example.com');

    $this->get("/sepet/geri-yukle/{$cart->id}")->assertForbidden();
    $response = $this->get(URL::temporarySignedRoute('store.cart.restore', now()->addHour(), ['cart' => $cart->id]))->assertRedirect('/sepet');
    expect(collect($response->headers->getCookies())->contains(fn ($c): bool => $c->getName() === 'cart_token'))->toBeTrue();
});

it('renders branded emails and lets admins preview them', function (): void {
    $order = orderWith($this);
    $html = (string) (new OrderConfirmation($order))->toMail(new AnonymousNotifiable)->render();
    expect($html)->toContain(store()->name())->toContain($order->number);

    $this->actingAs($this->admin)->get('/yonetim/eposta-onizleme/order.placed')->assertOk()->assertSee($order->number);
    $this->actingAs(User::factory()->editor()->create())->get('/yonetim/eposta-onizleme/order.placed')->assertForbidden();
    $this->actingAs($this->admin)->get('/yonetim/ayarlar/bildirimler')->assertOk();
    $this->actingAs($this->admin)->get('/yonetim/bildirim-kayitlari')->assertOk();
});

it('tells catalog staff about low stock in the panel', function (): void {
    $editor = User::factory()->editor()->create();
    resolve(RecordStockMovementAction::class)->handle($this->variant->fresh(), -8, StockMovementType::Sale);

    expect($editor->notifications()->where('data->title', 'Düşük stok')->exists())->toBeTrue();
});

it('applies admin-edited subject, intro and outro with escaped placeholders', function (): void {
    $order = orderWith($this);
    $order->shippingAddress()->update(['first_name' => '[Tıkla](https://kotu.example) **Ali**']);
    $settings = resolve(NotificationSettings::class);
    $settings->templates = ['order.placed' => ['subject' => "{magaza}: {siparis_no} alındı\nX", 'intro' => 'Sevgili {ad}, toplam {tutar}. <script>x</script>', 'outro' => 'Görüşmek üzere']];
    $settings->save();

    $mail = (new OrderConfirmation($order))->toMail(new AnonymousNotifiable);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe(store()->name().': '.$order->number.' alındı X')
        ->and($mail->introLines[0])->toStartWith('Sevgili \[Tıkla\]')
        ->and($html)->toContain('Görüşmek üzere')->toContain($order->grand_total->format())
        ->not->toContain('href="https://kotu.example"')->not->toContain('<script>x');

    // Düzenlenmemiş bildirim varsayılan metinle gider.
    expect((new PaymentReceived($order))->toMail(new AnonymousNotifiable)->subject)->toContain('Ödemeniz alındı');
});

it('validates templates in the panel and sends a test mail to the admin', function (): void {
    $order = orderWith($this);
    $this->actingAs($this->admin);

    Livewire\Livewire::test(ManageNotificationSettings::class)
        ->set('data.tpl.order__shipped.intro', 'Takip: {takip_no} {urun}')
        ->call('save')
        ->assertHasErrors(['data.tpl.order__shipped.intro']);

    Livewire\Livewire::test(ManageNotificationSettings::class)
        ->set('data.tpl.order__shipped.subject', 'Yolda: {siparis_no}')
        ->set('data.tpl.order__shipped.intro', 'Paketiniz {kargo_firmasi} ile yolda.')
        ->call('save')
        ->assertHasNoErrors();
    expect(resolve(NotificationSettings::class)->templates)->toBe(['order.shipped' => ['subject' => 'Yolda: {siparis_no}', 'intro' => 'Paketiniz {kargo_firmasi} ile yolda.', 'outro' => null]]);

    $this->get('/yonetim/eposta-onizleme/order.shipped')->assertOk()->assertSee('Paketiniz  ile yolda.', false); // henüz kargo yok → boş
    expect((new OrderShipped($order))->toMail(new AnonymousNotifiable)->subject)->toBe('Yolda: '.$order->number);

    Notification::fake();
    Livewire\Livewire::test(ManageNotificationSettings::class)
        ->callAction('testMail', data: ['code' => 'order.shipped'])->assertHasNoActionErrors();
    Notification::assertSentOnDemand(OrderShipped::class, fn ($n, array $c, $to): bool => $to->routes['mail'] === $this->admin->email && $c === ['mail']);
});

it('does not turn visitor text into links in admin alerts', function (): void {
    $html = (string) (new AdminAlert('admin.contact', 'Yeni iletişim mesajı', 'Konu: [Fatura](https://kotu.example)'))->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('Konu: [Fatura](https://kotu.example)')->not->toContain('href="https://kotu.example"');
});
