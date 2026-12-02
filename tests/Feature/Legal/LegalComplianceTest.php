<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Content\Actions\NewsletterActions;
use App\Domain\Content\Models\ContactMessage;
use App\Domain\Content\Models\NewsletterSubscriber;
use App\Domain\Customer\Models\Customer;
use App\Domain\Legal\Actions\LegalDocumentActions;
use App\Domain\Legal\Actions\RetentionActions;
use App\Domain\Legal\Enums\LegalDocumentType;
use App\Domain\Legal\Models\ConsentRecord;
use App\Domain\Legal\Models\DataSubjectRequest;
use App\Domain\Notification\Notifications\OrderConfirmation;
use App\Domain\Order\Models\LegalDocumentVersion;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use App\Settings\CommerceSettings;
use App\Settings\LegalSettings;
use App\Settings\MarketingSettings;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\LegalDocumentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
    $this->seed(LegalDocumentSeeder::class);
    $this->admin = User::factory()->admin()->create();
    $this->legal = resolve(LegalDocumentActions::class);
});

function publishDoc(LegalDocumentType $type, string $body = '<p>Metin</p>'): LegalDocumentVersion
{
    $doc = resolve(LegalDocumentActions::class)->saveDraft($type, ['title' => $type->getLabel(), 'body_template' => $body]);

    return resolve(LegalDocumentActions::class)->publish($doc, User::query()->firstOrFail());
}

it('publishes immutable, versioned legal texts', function (): void {
    $this->get('/yasal/kvkk-aydinlatma-metni')->assertNotFound(); // iskelet taslak

    $draft = LegalDocumentVersion::query()->where('type', 'privacy_notice')->sole();
    $this->legal->saveDraft(LegalDocumentType::PrivacyNotice, ['title' => 'KVKK Aydınlatma Metni', 'body_template' => '<p>Veri sorumlusu: X</p><script>alert(1)</script>'], $draft);
    $this->legal->publish($draft->fresh(), $this->admin);

    $this->get('/yasal/kvkk-aydinlatma-metni')->assertOk()->assertSee('Veri sorumlusu: X')->assertSee('Sürüm 1')->assertDontSee('<script>alert', false);
    $this->get('/')->assertSee('KVKK Aydınlatma Metni');
    expect($draft->fresh()->content_hash)->toHaveLength(64);

    expect(fn () => $draft->fresh()->update(['body_template' => '<p>değişti</p>']))->toThrow(LogicException::class)
        ->and(fn () => $draft->fresh()->delete())->toThrow(LogicException::class)
        ->and(fn () => $this->legal->saveDraft(LegalDocumentType::PrivacyNotice, ['title' => 'x', 'body_template' => 'y'], $draft->fresh()))->toThrow(LogicException::class);

    $v2 = $this->legal->saveDraft(LegalDocumentType::PrivacyNotice, ['title' => 'KVKK Aydınlatma Metni', 'body_template' => '<p>Yeni metin</p>']);
    expect($v2->version)->toBe(2);
    $this->get('/yasal/kvkk-aydinlatma-metni')->assertSee('Veri sorumlusu: X'); // taslak yayında değil
    $this->legal->publish($v2, $this->admin);
    $this->get('/yasal/kvkk-aydinlatma-metni')->assertSee('Yeni metin')->assertSee('Sürüm 2');
});

it('shows the cookie banner until a choice is made and records each category', function (): void {
    $m = resolve(MarketingSettings::class);
    $m->ga4_measurement_id = 'G-TEST1234';
    $m->save();

    $this->get('/')->assertSee('Tümünü reddet')->assertSee('Tümünü kabul et')->assertDontSee('googletagmanager', false);

    $response = $this->post('/cerez-tercihleri', ['choice' => 'none'])->assertRedirect();
    $cookie = collect($response->headers->getCookies())->first(fn ($c): bool => $c->getName() === 'cookie_consent');
    expect(json_decode((string) $cookie->getValue(), true))->toMatchArray(['a' => false, 'm' => false])
        ->and(ConsentRecord::query()->where('action', 'withdrawn')->where('source', 'cookie_banner')->count())->toBe(2);

    $this->withUnencryptedCookie('cookie_consent', $cookie->getValue())->get('/')->assertDontSee('x-data="{ open: true', false);

    $all = $this->post('/cerez-tercihleri', ['choice' => 'all']);
    $value = collect($all->headers->getCookies())->first(fn ($c): bool => $c->getName() === 'cookie_consent')->getValue();
    $this->withUnencryptedCookie('cookie_consent', $value)->get('/')->assertSee('gtag/js?id=G-TEST1234', false);

    // Çerez politikası yeni sürüme geçince onay yeniden istenir.
    publishDoc(LegalDocumentType::CookiePolicy);
    $this->withUnencryptedCookie('cookie_consent', $value)->get('/')->assertDontSee('gtag/js', false)->assertSee('Tümünü reddet');
});

it('keeps an append-only consent trail with the text version shown', function (): void {
    $notice = publishDoc(LegalDocumentType::PrivacyNotice);
    publishDoc(LegalDocumentType::CommercialMessageConsent);

    $this->post('/kayit', [
        'first_name' => 'Ali', 'last_name' => 'Veli', 'email' => 'ali@example.com', 'password' => 'Guclu-Sifre-42',
        'password_confirmation' => 'Guclu-Sifre-42', 'accept_privacy' => '1', 'marketing' => '1',
    ]);
    $customer = Customer::query()->sole();

    $records = ConsentRecord::query()->where('customer_id', $customer->id)->get();
    expect($records->pluck('purpose')->sort()->values()->all())->toBe(['commercial_email', 'privacy_notice'])
        ->and($records->firstWhere('purpose', 'privacy_notice')->legal_document_version_id)->toBe($notice->id)
        ->and($records->firstWhere('purpose', 'commercial_email')->iys_status)->toBe('pending');

    $this->put('/hesabim/bilgilerim', ['first_name' => 'Ali', 'last_name' => 'Veli', 'email' => 'ali@example.com', 'marketing' => '0']);
    expect(ConsentRecord::query()->where('customer_id', $customer->id)->where('action', 'withdrawn')->count())->toBe(1);

    $sub = NewsletterSubscriber::query()->forceCreate(['email' => 'bulten@example.com', 'status' => 'pending']);
    resolve(NewsletterActions::class)->confirm($sub);
    expect(ConsentRecord::query()->where('source', 'newsletter')->where('action', 'granted')->exists())->toBeTrue();

    expect(fn () => ConsentRecord::query()->first()->delete())->toThrow(LogicException::class);
});

it('takes KVKK applications with a legal deadline', function (): void {
    $this->get('/kvkk-basvuru')->assertOk();
    $this->post('/kvkk-basvuru', ['name' => 'Zeynep', 'email' => 'z@example.com', 'request_type' => 'access', 'details' => 'Hangi verilerimi işliyorsunuz?'])
        ->assertSessionHas('dsr_ok');
    $this->post('/kvkk-basvuru', ['name' => 'Bot', 'email' => 'b@example.com', 'request_type' => 'access', 'details' => 'spam spam spam', 'website' => 'x']);

    $dsr = DataSubjectRequest::query()->sole();
    expect($dsr->reference)->toStartWith('KVKK-')->and($dsr->due_at->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and($this->admin->notifications()->where('data->title', 'like', 'KVKK başvurusu%')->exists())->toBeTrue();

    $this->actingAs($this->admin)->get('/yonetim/kvkk-basvurulari')->assertOk()->assertSee($dsr->reference);
    $this->actingAs(User::factory()->support()->create())->get('/yonetim/kvkk-basvurulari')->assertForbidden();
});

it('shows the lowest price of the 30 days before a discount', function (): void {
    $settings = resolve(CommerceSettings::class);
    $settings->show_lowest_price_30_days = true;
    $settings->save();

    $this->travel(-40)->days();
    $product = makeProduct(['name' => 'İndirimli Tesbih'], ['price' => Money::parse('1.000,00'), 'stock' => 5]);
    resolve(PublishProductAction::class)->handle($product);
    $variant = $product->defaultVariant()->first();
    $this->travelBack();

    $this->travel(-20)->days();
    resolve(UpdateVariantPricingAction::class)->handle($variant->fresh(), Money::parse('900,00'));
    $this->travel(10)->days();
    resolve(UpdateVariantPricingAction::class)->handle($variant->fresh(), Money::parse('1.200,00'));
    $this->travelBack();

    resolve(UpdateVariantPricingAction::class)->handle($variant->fresh(), Money::parse('1.200,00'), Money::parse('950,00'));

    $this->get('/urun/'.$product->slug)->assertOk()->assertSee('Son 30 günün en düşük fiyatı')->assertSee('₺900,00', false);
});

it('attaches the accepted agreements to the order confirmation', function (): void {
    Notification::fake();
    BankAccount::query()->create(['bank_name' => 'Test', 'account_holder' => 'Mağaza', 'iban' => 'TR330006100519786457841326']);
    $product = makeProduct(['name' => 'Sözleşmeli Tesbih'], ['price' => Money::parse('300,00'), 'stock' => 5]);
    resolve(PublishProductAction::class)->handle($product);

    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $product->defaultVariant->id]));
    $this->get('/odeme');
    $id = session('checkout_id');
    $quote = resolve(CheckoutService::class)->quote(CheckoutSession::query()->findOrFail($id)->cart, checkoutPayload()['shipping_method_id'], 34, false, PaymentMethod::BankTransfer)->quoteHash();
    $this->post('/odeme', checkoutPayload(['checkout' => $id, 'quote' => $quote]));
    $order = Order::query()->sole();

    Notification::assertSentOnDemand(OrderConfirmation::class, function (OrderConfirmation $n) use ($order): bool {
        $mail = $n->toMail(new AnonymousNotifiable);

        return count($mail->rawAttachments) === 2
            && str_contains($mail->rawAttachments[0]['data'], $order->number)
            && str_contains($mail->rawAttachments[1]['data'], 'Sözleşmeli Tesbih');
    });
});

it('destroys expired personal data but keeps orders', function (): void {
    $old = ContactMessage::query()->forceCreate(['name' => 'Eski', 'email' => 'e@example.com', 'subject' => 's', 'message' => 'm', 'status' => 'read', 'created_at' => now()->subDays(800)]);
    $new = ContactMessage::query()->forceCreate(['name' => 'Yeni', 'email' => 'y@example.com', 'subject' => 's', 'message' => 'm', 'status' => 'new']);

    $counts = resolve(RetentionActions::class)->run();

    expect($counts['contact_messages'])->toBe(1)->and(ContactMessage::query()->find($old->id))->toBeNull()
        ->and(ContactMessage::query()->find($new->id))->not->toBeNull();
    $this->assertDatabaseHas('activity_log', ['log_name' => 'retention']);
});

it('shows seller information and gives admins the legal screens', function (): void {
    $legal = resolve(LegalSettings::class);
    $legal->company_title = 'Tesbih Ticaret Ltd. Şti.';
    $legal->mersis_number = '0123456789012345';
    $legal->etbis_number = 'ETBIS-1234';
    $legal->save();

    $this->get('/')->assertSee('Tesbih Ticaret Ltd. Şti.')->assertSee('MERSİS 0123456789012345')->assertSee('KVKK başvurusu')->assertSee('Çerez ayarları');

    $this->actingAs($this->admin);
    foreach (['yasal-metinler', 'riza-kayitlari', 'kvkk-basvurulari', 'ayarlar/yasal'] as $path) {
        $this->get("/yonetim/{$path}")->assertOk();
    }
    $this->actingAs(User::factory()->editor()->create())->get('/yonetim/yasal-metinler')->assertForbidden();
});
