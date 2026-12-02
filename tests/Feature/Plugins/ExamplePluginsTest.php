<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Content\Actions\UpdateThemeRegionsAction;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Plugin\Actions\ActivatePluginAction;
use App\Domain\Plugin\Actions\UpdatePluginSettingsAction;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use App\Support\Blocks\BlockRegistry;
use App\Support\Plugins\PluginPanelBridge;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Plugins\Webhook\Filament\DeliveryResource;
use Plugins\Webhook\Models\Delivery;
use Plugins\Webhook\SendWebhook;
use Plugins\Webhook\UrlGuard;
use Plugins\WhatsappDestek\Plugin;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class]);
    $this->admin = User::factory()->superAdmin()->create();
});

it('whatsapp-destek: floating button, product link and its own block', function (): void {
    resolve(UpdatePluginSettingsAction::class)->handle('whatsapp-destek', ['phone' => '+90 532 123 45 67', 'message' => 'Selam & merhaba', 'position' => 'left'], $this->admin);
    resolve(ActivatePluginAction::class)->handle('whatsapp-destek', $this->admin);
    expect(Plugin::link('123', ''))->toBeNull(); // geçersiz numarada hiçbir şey gösterilmez (sınıf etkinleştirmeyle yüklenir)

    $this->get('/')->assertOk()
        ->assertSee('href="https://wa.me/905321234567?text=Selam%20%26%20merhaba"', false)
        ->assertSee('left-4', false);

    $product = makeProduct(['name' => 'Oltu Taşı Tesbih'], ['price' => Money::parse('250,00'), 'stock' => 2]);
    resolve(PublishProductAction::class)->handle($product);
    $this->get('/urun/'.$product->slug)->assertOk()->assertSee('Bu ürünü WhatsApp')->assertSee('Oltu%20Ta%C5%9F%C4%B1%20Tesbih', false);

    expect(resolve(BlockRegistry::class)->get('whatsapp-iletisim'))->not->toBeNull();
    resolve(UpdateThemeRegionsAction::class)->handle('sade', 'home', [['type' => 'whatsapp-iletisim', 'settings' => ['title' => 'Bize yazın']]], $this->admin);
    $this->get('/')->assertSee('Bize yazın');
});

it('webhook: signs order events, logs deliveries and refuses internal addresses', function (): void {
    Http::fake(['https://hooks.example.test/*' => Http::response(['ok' => true])]);

    resolve(ActivatePluginAction::class)->handle('webhook', $this->admin);
    app()->instance(UrlGuard::class, new class extends UrlGuard
    {
        protected function resolve(string $host): array
        {
            return $host === 'ic.example.test' ? ['10.0.0.5'] : ['8.8.8.8'];
        }
    });
    resolve(UpdatePluginSettingsAction::class)->handle('webhook', ['url' => 'https://hooks.example.test/siparis', 'secret' => 'imza-anahtari'], $this->admin);
    expect($this->admin->can('plugin.webhook.view_deliveries'))->toBeTrue();

    // Gerçek ödeme akışıyla sipariş → OrderPlaced
    BankAccount::query()->create(['bank_name' => 'Test', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
    $product = makeProduct(['name' => 'Webhook Ürünü'], ['price' => Money::parse('100,00'), 'stock' => 5]);
    resolve(PublishProductAction::class)->handle($product);
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $product->defaultVariant()->first()->id])->assertRedirect('/sepet'));
    $this->get('/odeme')->assertOk();
    $session = CheckoutSession::query()->findOrFail(session('checkout_id'));
    $quote = resolve(CheckoutService::class)->quote($session->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::BankTransfer)->quoteHash();
    $this->post('/odeme', checkoutPayload(['checkout' => $session->id, 'quote' => $quote]))->assertRedirect();
    $order = Order::query()->latest('id')->firstOrFail();

    Http::assertSent(function (Request $request) use ($order): bool {
        $body = $request->body();

        return $request->url() === 'https://hooks.example.test/siparis'
            && $request->header('X-Tesbih-Event')[0] === 'order.placed'
            && $request->header('X-Tesbih-Signature')[0] === 'sha256='.hash_hmac('sha256', $body, 'imza-anahtari')
            && $request['data']['order']['number'] === $order->number
            && $request['data']['order']['total'] === $order->grand_total->amount
            && ! str_contains($body, (string) $order->email); // kişisel veri gönderilmez
    });
    $delivery = Delivery::query()->sole();
    expect($delivery->success)->toBeTrue()->and($delivery->status_code)->toBe(200)->and($delivery->reference)->toBe($order->number);

    // İç ağ adresi: istek gitmez, kayıt hatayla düşer
    resolve(UpdatePluginSettingsAction::class)->handle('webhook', ['url' => 'https://ic.example.test/x', 'order_placed' => true, 'order_status' => true], $this->admin);
    (new SendWebhook('11111111-1111-1111-1111-111111111111', 'order.placed', 'X', ['order' => []]))->handle(resolve(UrlGuard::class));
    expect(Delivery::query()->where('uuid', '11111111-1111-1111-1111-111111111111')->value('error'))->toContain('iç ağ');
    Http::assertSentCount(1);

    // Panel: eklenti kaynağı köprü üzerinden panele eklenir (gerçekte bir sonraki istekte panel yeniden kurulurken).
    $panel = Filament::getPanel('admin');
    (new PluginPanelBridge)->register($panel);
    expect($panel->getResources())->toContain(DeliveryResource::class);

    $this->actingAs($this->admin);
    expect(DeliveryResource::canViewAny())->toBeTrue()
        ->and(DeliveryResource::getEloquentQuery()->pluck('reference')->all())->toContain($order->number);
    $this->actingAs(User::factory()->admin()->create());
    expect(DeliveryResource::canViewAny())->toBeFalse(); // izin yalnızca Süper Admin'de (atanmadıkça)
});
