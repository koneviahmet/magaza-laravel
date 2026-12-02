<?php

declare(strict_types=1);

use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customer\Models\Customer;
use App\Domain\Order\Actions\CancelOrderAction;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Promotion\Actions\GenerateCouponsAction;
use App\Domain\Promotion\Actions\SavePromotionAction;
use App\Domain\Promotion\Models\Coupon;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Models\PromotionRedemption;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Resources\Marketing\Pages\CreatePromotion;
use App\Filament\Resources\Marketing\Pages\EditPromotion;
use App\Models\User;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
    BankAccount::query()->create(['bank_name' => 'Test', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
    $this->category = resolve(CategoryActions::class)->save(['name' => 'Kehribar']);
    $this->product = makeProduct(['name' => 'Kehribar Kampanya', 'categories' => [$this->category->id], 'primary_category_id' => $this->category->id], ['price' => Money::parse('500,00'), 'stock' => 20]);
    resolve(PublishProductAction::class)->handle($this->product);
    $this->variant = $this->product->defaultVariant()->first();
    $this->other = makeProduct(['name' => 'Seccade'], ['price' => Money::parse('200,00'), 'stock' => 20]);
    resolve(PublishProductAction::class)->handle($this->other);
});

function promo(array $data): Promotion
{
    return resolve(SavePromotionAction::class)->handle(null, ['name' => 'Test', 'label' => 'İndirim', 'type' => 'coupon', 'action_type' => 'percentage_off', 'action_config' => ['percent' => 10], ...$data]);
}

function couponFor(Promotion $p, string $code, ?int $limit = null): Coupon
{
    return resolve(GenerateCouponsAction::class)->single($p, $code, $limit);
}

/** Sepete ekler (varsa kupon uygular) ve havale ile sipariş verir. */
function promoCheckout($test, ?string $coupon = null, array $overrides = [], int $qty = 1, ?int $variantId = null): TestResponse
{
    keepCartCookie($test, $test->post('/sepet', ['variant_id' => $variantId ?? $test->variant->id, 'quantity' => $qty]));
    if ($coupon !== null) {
        $test->post('/sepet/kupon', ['code' => $coupon]);
    }
    $test->get('/odeme')->assertOk();
    $id = session('checkout_id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::BankTransfer)->quoteHash();

    return $test->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote, ...$overrides]));
}

it('applies an automatic category campaign everywhere and records it on the order', function (): void {
    promo(['type' => 'automatic', 'label' => 'Kehribarda %20', 'action_config' => ['percent' => 20], 'category_ids' => [$this->category->id]]);

    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id, 'quantity' => 2]));
    $this->post('/sepet', ['variant_id' => $this->other->defaultVariant->id]);
    $this->get('/sepet')->assertOk()->assertSee('Kehribarda %20')->assertSee('−₺200,00', false);

    $this->flushSession();
    $this->defaultCookies = []; // yeni ziyaretçi
    promoCheckout($this, qty: 2);
    $order = Order::query()->with(['items', 'adjustments'])->latest('id')->firstOrFail();

    expect($order->subtotal->amount)->toBe(100000)
        ->and($order->discount_total->amount)->toBe(20000)
        ->and($order->grand_total->amount)->toBe(100000 - 20000 + 7990)
        ->and($order->items->first()->discount_amount->amount)->toBe(20000)
        ->and($order->adjustments->first()->label)->toBe('Kehribarda %20')
        ->and($order->vat_breakdown[0]['base'] + $order->vat_breakdown[0]['vat'])->toBe(80000 + 7990)
        ->and(Promotion::query()->first()->usage_count)->toBe(1);

    // Kampanya sonradan silinse de sipariş kaydı değişmez.
    Promotion::query()->first()->delete();
    expect($order->fresh()->discount_total->amount)->toBe(20000)->and($order->adjustments()->first()->label)->toBe('Kehribarda %20');
});

it('rejects unknown, inactive and other customers coupons with the same message', function (): void {
    $p = promo([]);
    couponFor($p, 'PASIF')->forceFill(['is_active' => false])->save();
    couponFor($p, 'OZEL')->forceFill(['customer_id' => Customer::factory()->create()->id])->save();
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));

    foreach (['YOKBOYLE', 'PASIF', 'OZEL'] as $code) {
        $this->post('/sepet/kupon', ['code' => $code])->assertSessionHasErrors(['code' => 'Kupon geçersiz veya süresi dolmuş.']);
    }
});

it('applies a coupon, explains unmet conditions and can be removed', function (): void {
    $p = promo(['label' => 'Hoş geldin', 'action_type' => 'fixed_amount_off', 'action_config' => ['amount' => 5000], 'min_subtotal' => Money::parse('600,00')]);
    couponFor($p, 'HOSGELDIN');
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));

    $this->post('/sepet/kupon', ['code' => ' hoşgeldin '])->assertSessionHas('cart_status', 'Kupon eklendi.');
    $this->get('/sepet')->assertSee('HOSGELDIN')->assertSee('₺600,00 ve üzeri', false)->assertDontSee('Hoş geldin');

    $this->post('/sepet', ['variant_id' => $this->other->defaultVariant->id]);
    $this->get('/sepet')->assertSee('Hoş geldin')->assertSee('−₺50,00', false);

    $this->delete('/sepet/kupon')->assertSessionHas('cart_status');
    $this->get('/sepet')->assertDontSee('HOSGELDIN');
});

it('gives free shipping with a coupon', function (): void {
    couponFor(promo(['label' => 'Kargo bedava', 'action_type' => 'free_shipping', 'action_config' => []]), 'KARGO');

    promoCheckout($this, 'KARGO');
    $order = Order::query()->sole();

    expect($order->shipping_total->amount)->toBe(7990)
        ->and($order->discount_total->amount)->toBe(7990)
        ->and($order->grand_total->amount)->toBe(50000)
        ->and($order->adjustments()->first()->target)->toBe('shipping');
});

it('lets a single use coupon be used only once and frees it when the order is cancelled', function (): void {
    couponFor(promo(['action_config' => ['percent' => 10]]), 'TEKSEFER', 1);

    // İki ayrı ziyaretçi aynı kuponu sepete ekler.
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));
    $this->post('/sepet/kupon', ['code' => 'TEKSEFER'])->assertSessionHas('cart_status');
    $this->get('/odeme');
    $firstId = session('checkout_id');
    $firstQuote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($firstId)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::BankTransfer)->quoteHash();
    $firstCookie = $this->defaultCookies;

    $this->flushSession();
    $this->defaultCookies = [];
    promoCheckout($this, 'TEKSEFER', ['email' => 'ilk@example.com']);
    expect(Order::query()->count())->toBe(1)->and(Coupon::query()->first()->usage_count)->toBe(1);

    // İlk ziyaretçi şimdi siparişi tamamlamaya çalışır: kupon artık kullanılamaz.
    $this->flushSession();
    $this->defaultCookies = $firstCookie;
    $this->withSession(['checkout_id' => $firstId])
        ->post('/odeme', checkoutPayload(['checkout' => $firstId, 'quote' => $firstQuote, 'email' => 'ikinci@example.com']))
        ->assertSessionHas('checkout_error');
    expect(Order::query()->count())->toBe(1);

    // Sipariş iptal edilince kupon tekrar kullanılabilir.
    resolve(CancelOrderAction::class)->handle(Order::query()->sole(), Actor::system(), CancelReason::CustomerRequest);
    expect(Coupon::query()->first()->usage_count)->toBe(0)
        ->and(PromotionRedemption::query()->first()->status)->toBe('released')
        ->and(Promotion::query()->first()->usage_count)->toBe(0);
});

it('enforces per customer limits and first order coupons by email for guests', function (): void {
    couponFor(promo(['label' => 'Bir kez', 'usage_limit_per_customer' => 1]), 'BIRKEZ');
    couponFor(promo(['label' => 'İlk sipariş', 'first_order_only' => true]), 'ILK');

    promoCheckout($this, 'BIRKEZ', ['email' => 'ayse@example.com']);
    expect(Order::query()->count())->toBe(1);

    $this->flushSession();
    $this->defaultCookies = [];
    promoCheckout($this, 'BIRKEZ', ['email' => 'AYSE@example.com'])->assertSessionHas('checkout_error');

    $this->flushSession();
    $this->defaultCookies = [];
    promoCheckout($this, 'ILK', ['email' => 'ayse@example.com'])->assertSessionHas('checkout_error');
    expect(Order::query()->count())->toBe(1);
});

it('rate limits coupon attempts', function (): void {
    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id]));
    // Test istemcisi her istekte yeni oturum açtığı için IP sınırı (30/saat) sınanır; oturum sınırı 10/dk.
    foreach (range(1, 30) as $i) {
        $this->post('/sepet/kupon', ['code' => "DENEME{$i}"]);
    }
    $this->post('/sepet/kupon', ['code' => 'DENEME31'])->assertTooManyRequests();
});

it('validates promotion settings and generates unique batch codes', function (): void {
    expect(fn (): Promotion => promo(['action_type' => 'buy_x_pay_y', 'action_config' => ['buy' => 2, 'pay' => 2]]))
        ->toThrow(ValidationException::class);
    expect(fn (): Promotion => promo(['action_config' => ['percent' => 150]]))->toThrow(ValidationException::class);

    $p = promo([]);
    resolve(GenerateCouponsAction::class)->batch($p, 300, 'YAZ', 10);
    $codes = Coupon::query()->pluck('code');

    expect($codes)->toHaveCount(300)->and($codes->unique())->toHaveCount(300)
        ->and($codes->every(fn (string $c): bool => (bool) preg_match('/^YAZ[A-HJKMNP-Z2-9]{10}$/', $c)))->toBeTrue();
});

it('lets marketing staff manage promotions from the panel', function (): void {
    $this->actingAs(User::factory()->support()->create())->get('/yonetim/kampanyalar')->assertForbidden();

    $this->actingAs(User::factory()->editor()->create());
    $this->get('/yonetim/kampanyalar')->assertOk();

    Livewire::test(CreatePromotion::class)
        ->fillForm(['name' => 'Kış', 'label' => 'Kış indirimi', 'type' => 'coupon', 'action_type' => 'fixed_amount_off', 'action_config' => ['amount' => '75,50'], 'priority' => 100])
        ->call('create')
        ->assertHasNoFormErrors();

    $p = Promotion::query()->sole();
    expect($p->action_config)->toBe(['amount' => 7550]);
    $this->get("/yonetim/kampanyalar/{$p->id}/duzenle")->assertOk();
    Livewire::test(EditPromotion::class, ['record' => $p->id])
        ->assertSchemaStateSet(['label' => 'Kış indirimi', 'action_config.amount' => '75,50']);
});

it('validates tier order and shows the next-tier hint in the cart', function (): void {
    expect(fn (): Promotion => promo(['action_type' => 'tiered_percentage', 'action_config' => ['tier1_min' => 100_000, 'tier1_percent' => 10, 'tier2_min' => 50_000, 'tier2_percent' => 15]]))
        ->toThrow(ValidationException::class);

    promo(['type' => 'automatic', 'label' => 'Kademeli', 'action_type' => 'tiered_percentage', 'action_config' => ['tier1_min' => 100_000, 'tier1_percent' => 5, 'tier2_min' => 150_000, 'tier2_percent' => 10]]);

    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->variant->id, 'quantity' => 1])); // 500 ₺
    $this->get('/sepet')->assertSee('daha ekleyin, %5 indirim', false);

    $this->patch('/sepet/'.CartItem::query()->value('id'), ['quantity' => 2]); // 1.000 ₺ → %5
    $this->get('/sepet')->assertSee('Kademeli')->assertSee('−₺50,00', false)->assertSee('daha ekleyin, %10 indirim', false);
});

it('saves tiered promotions from the panel with Turkish amounts', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreatePromotion::class)
        ->fillForm(['name' => 'Kademe', 'label' => 'Kademeli', 'type' => 'automatic', 'action_type' => 'tiered_percentage',
            'action_config' => ['tier1_min' => '500,00', 'tier1_percent' => 5, 'tier2_min' => '1.000,00', 'tier2_percent' => 10]])
        ->call('create')->assertHasNoErrors();

    expect(Promotion::query()->where('name', 'Kademe')->value('action_config'))->toEqual(['tier1_min' => 50_000, 'tier1_percent' => 5, 'tier2_min' => 100_000, 'tier2_percent' => 10]);
});

it('shows public automatic campaigns as badges and on the campaigns pages', function (): void {
    $public = promo(['type' => 'automatic', 'label' => 'Kehribarda %20', 'is_public' => true, 'description' => 'Tüm kehribar tesbihlerde.',
        'action_config' => ['percent' => 20], 'category_ids' => [$this->category->id], 'min_subtotal' => 30_000, 'ends_at' => now()->addWeek()]);
    promo(['type' => 'automatic', 'label' => 'Gizli kampanya', 'action_config' => ['percent' => 5]]);

    expect($public->slug)->toBe('kehribarda-20');

    $this->get('/urun/'.$this->product->slug)->assertOk()->assertSee('Kehribarda %20')->assertSee('/kampanya/kehribarda-20', false)->assertDontSee('Gizli kampanya');
    $this->get('/urun/'.$this->other->slug)->assertOk()->assertDontSee('Kehribarda %20'); // kapsam dışı
    $this->get('/kategori/kehribar')->assertOk()->assertSee('Kehribarda %20');

    $this->get('/kampanyalar')->assertOk()->assertSee('Kehribarda %20')->assertDontSee('Gizli kampanya');
    $this->get('/kampanya/kehribarda-20')->assertOk()
        ->assertSee('Tüm kehribar tesbihlerde.')->assertSee('₺300,00 ve üzeri', false)
        ->assertSee('Kehribar Kampanya')->assertDontSee('Seccade');
    $this->get('/')->assertSee(route('store.campaigns'), false);

    // Bitince rozet ve sayfa kaybolur (önbellek olsa bile tarih istek anında denetlenir).
    $this->travel(8)->days();
    $this->get('/urun/'.$this->product->slug)->assertDontSee('Kehribarda %20');
    $this->get('/kampanya/kehribarda-20')->assertNotFound();
});

it('never badges a product the cart engine would not discount', function (): void {
    $p = promo(['type' => 'automatic', 'label' => 'İndirimsizlere %10', 'is_public' => true, 'action_config' => ['percent' => 10], 'exclude_sale_items' => true]);
    resolve(UpdateVariantPricingAction::class)->handle($this->variant, Money::parse('500,00'), Money::parse('450,00'));

    $this->get('/urun/'.$this->product->slug)->assertDontSee('İndirimsizlere %10');
    $this->get('/urun/'.$this->other->slug)->assertSee('İndirimsizlere %10');

    // Kupon kampanyası rozet almaz, kodu sayfada görünmez.
    $coupon = promo(['label' => 'Kuponla %15', 'is_public' => true, 'action_config' => ['percent' => 15]]);
    couponFor($coupon, 'GIZLIKOD');
    $this->get('/urun/'.$this->other->slug)->assertDontSee('Kuponla %15');
    $this->get('/kampanya/'.$coupon->slug)->assertOk()->assertSee('Kupon koduyla geçerlidir')->assertDontSee('GIZLIKOD');
    expect($p->refresh()->slug)->toBe('indirimsizlere-10');
});

it('rejects malformed campaign slugs', function (): void {
    expect(fn (): Promotion => promo(['is_public' => true, 'slug' => 'Kötü Adres!']))->toThrow(ValidationException::class);
});
