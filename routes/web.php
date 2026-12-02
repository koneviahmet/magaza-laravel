<?php

declare(strict_types=1);

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Admin\MailPreviewController;
use App\Http\Controllers\Admin\OrderPrintController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\Installer\InstallerApiController;
use App\Http\Controllers\Installer\InstallerController;
use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\Store\CampaignController;
use App\Http\Controllers\Store\CartController;
use App\Http\Controllers\Store\CheckoutController;
use App\Http\Controllers\Store\ContentController;
use App\Http\Controllers\Store\LegalController;
use App\Http\Controllers\Store\NotificationController;
use App\Http\Controllers\Store\OrderController;
use App\Http\Controllers\Store\SeoController;
use App\Http\Controllers\Store\StoreController;
use App\Http\Controllers\Store\ThemeAssetController;
use App\Http\Controllers\Store\ThemePreviewController;
use App\Http\Middleware\ApplyTheme;
use App\Http\Middleware\EnsureCustomerIsActive;
use App\Http\Middleware\Installer\InstallerApiGate;
use App\Http\Middleware\Installer\InstallerGate;
use App\Http\Middleware\StorefrontMaintenance;
use App\Http\Middleware\VerifyTurnstile;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;

// Mağaza önyüzü — görünümler aktif temadan.
Route::middleware([ApplyTheme::class, StorefrontMaintenance::class])->name('store.')->group(function (): void {
    Route::get('/', [StoreController::class, 'home'])->name('home');
    Route::get('/kategori/{slug}', [StoreController::class, 'category'])->name('category')->where('slug', '[a-z0-9-]+');
    Route::get('/marka/{slug}', [StoreController::class, 'brand'])->name('brand')->where('slug', '[a-z0-9-]+');
    Route::get('/urun/{slug}', [StoreController::class, 'product'])->name('product')->where('slug', '[a-z0-9-]+');
    Route::get('/ara', [StoreController::class, 'search'])->name('search')->middleware('throttle:60,1');
    Route::get('/kampanyalar', [CampaignController::class, 'index'])->name('campaigns');
    Route::get('/onizleme/{token}', [ThemePreviewController::class, 'enter'])->name('theme.preview')->middleware(['signed', 'throttle:30,1'])->where('token', '[A-Za-z0-9]{40}');
    Route::get('/onizleme-bitir', [ThemePreviewController::class, 'leave'])->name('theme.preview.leave');
    Route::get('/kampanya/{slug}', [CampaignController::class, 'show'])->name('campaign')->where('slug', '[a-z0-9-]+');

    // İçerik: sayfalar, blog, iletişim, bülten
    Route::get('/sayfa/{slug}', [ContentController::class, 'page'])->name('page')->where('slug', '[a-z0-9-]+');
    Route::get('/blog', [ContentController::class, 'blogIndex'])->name('blog.index');
    Route::get('/blog/kategori/{category}', [ContentController::class, 'blogIndex'])->name('blog.category')->where('category', '[a-z0-9-]+');
    Route::get('/blog/etiket/{tag}', [ContentController::class, 'blogTag'])->name('blog.tag')->where('tag', '[a-z0-9-]+');
    Route::get('/blog/{slug}', [ContentController::class, 'blogShow'])->name('blog.show')->where('slug', '[a-z0-9-]+');
    Route::get('/iletisim', [ContentController::class, 'contact'])->name('contact');
    Route::post('/iletisim', [ContentController::class, 'submitContact'])->name('contact.submit')->middleware(['throttle:contact', VerifyTurnstile::class]);
    Route::post('/bulten', [ContentController::class, 'subscribe'])->name('newsletter.subscribe')->middleware(['throttle:contact', VerifyTurnstile::class]);
    Route::get('/bulten/onay/{subscriber}', [ContentController::class, 'confirmNewsletter'])->name('newsletter.confirm')->middleware('signed')->whereNumber('subscriber');
    Route::get('/bulten/ayril/{subscriber}', [ContentController::class, 'unsubscribe'])->name('newsletter.unsubscribe')->middleware('signed')->whereNumber('subscriber');
    // Yasal metinler, çerez tercihleri, KVKK başvurusu
    Route::get('/yasal/{slug}', [LegalController::class, 'show'])->name('legal')->where('slug', '[a-z0-9-]+');
    Route::post('/cerez-tercihleri', [LegalController::class, 'cookies'])->name('cookies.save')->middleware('throttle:30,1');
    Route::get('/kvkk-basvuru', [LegalController::class, 'dsrForm'])->name('dsr');
    Route::post('/kvkk-basvuru', [LegalController::class, 'dsrSubmit'])->name('dsr.submit')->middleware(['throttle:contact', VerifyTurnstile::class]);
    Route::post('/stok-bildirimi', [NotificationController::class, 'subscribeStockAlert'])->name('stock-alert.subscribe')->middleware(['throttle:contact', VerifyTurnstile::class]);
    Route::get('/stok-bildirimi/onay/{alert}', [NotificationController::class, 'confirmStockAlert'])->name('stock-alert.confirm')->middleware('signed')->whereNumber('alert');
    Route::get('/sepet/geri-yukle/{cart}', [NotificationController::class, 'restoreCart'])->name('cart.restore')->middleware(['signed', 'throttle:30,1'])->whereNumber('cart');

    // Sepet
    Route::get('/sepet', [CartController::class, 'show'])->name('cart');
    Route::middleware('throttle:cart')->group(function (): void {
        Route::post('/sepet', [CartController::class, 'add'])->name('cart.add');
        Route::patch('/sepet/{item}', [CartController::class, 'update'])->name('cart.update')->whereNumber('item');
        Route::delete('/sepet/{item}', [CartController::class, 'remove'])->name('cart.remove')->whereNumber('item');
        Route::delete('/sepet/kupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
    });

    Route::post('/sepet/kupon', [CartController::class, 'applyCoupon'])->name('cart.coupon')->middleware('throttle:coupon');

    // Ödeme
    Route::get('/odeme', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('/odeme/hesapla', [CheckoutController::class, 'quote'])->name('checkout.quote')->middleware('throttle:cart');
    Route::post('/odeme/sozlesme/{type}', [CheckoutController::class, 'agreement'])->name('checkout.agreement')->middleware('throttle:cart');
    Route::post('/odeme', [CheckoutController::class, 'place'])->name('checkout.place')->middleware('throttle:checkout');

    // Sipariş onayı (gizli bağlantı)
    Route::get('/siparis/{number}', [OrderController::class, 'show'])->name('order')->where('number', '[A-Z0-9-]+');
    Route::get('/siparis/{number}/goruntule', [OrderController::class, 'show'])->name('order.signed')->where('number', '[A-Z0-9-]+')->middleware('signed');
    Route::post('/siparis/{number}/ode', [PaymentController::class, 'pay'])->name('order.pay')->where('number', '[A-Z0-9-]+')->middleware('throttle:checkout');
    Route::post('/siparis/{number}/iptal', [OrderController::class, 'cancel'])->name('order.cancel')->where('number', '[A-Z0-9-]+')->middleware('throttle:checkout');
    Route::post('/siparis/{number}/iade', [OrderController::class, 'requestReturn'])->name('order.return')->where('number', '[A-Z0-9-]+')->middleware('throttle:checkout');

    // Hesabım (müşteri oturumu — personel oturumundan ayrı guard)
    Route::middleware(['auth:customer', EnsureCustomerIsActive::class])->prefix('hesabim')->name('account.')->group(function (): void {
        Route::get('/', [AccountController::class, 'dashboard'])->name('dashboard');
        Route::get('/bilgilerim', [AccountController::class, 'profile'])->name('profile');
        Route::get('/favorilerim', [AccountController::class, 'wishlist'])->name('wishlist');

        Route::get('/adreslerim', [AddressController::class, 'index'])->name('addresses');
        Route::get('/adreslerim/yeni', [AddressController::class, 'create'])->name('addresses.create');
        Route::post('/adreslerim', [AddressController::class, 'store'])->name('addresses.store')->middleware('throttle:30,1');
        Route::get('/adreslerim/{address}/duzenle', [AddressController::class, 'edit'])->name('addresses.edit')->whereNumber('address');
        Route::put('/adreslerim/{address}', [AddressController::class, 'update'])->name('addresses.update')->whereNumber('address')->middleware('throttle:30,1');
        Route::delete('/adreslerim/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy')->whereNumber('address');
        Route::post('/adreslerim/{address}/varsayilan', [AddressController::class, 'makeDefault'])->name('addresses.default')->whereNumber('address');

        // Sipariş geçmişi ve kişisel veriler: doğrulanmış e-posta gerekir.
        Route::middleware('verified')->group(function (): void {
            Route::get('/siparislerim', [AccountController::class, 'orders'])->name('orders');
            Route::get('/siparislerim/{number}', [AccountController::class, 'order'])->name('orders.show')->where('number', '[A-Z0-9-]+');
        });

        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/gizlilik', [AccountController::class, 'privacy'])->name('privacy');
            Route::get('/guvenlik', [AccountController::class, 'security'])->name('security');
            // Fortify'ın 2FA uçları POST/DELETE; şifre onayı sonrası dönülen GET adresi güvenlik sayfasına gider.
            // Route::redirect tüm metotları kaydeder ve Fortify'ın POST/DELETE uçlarını ezer → yalnızca GET.
            Route::get('/iki-adimli-dogrulama', RedirectController::class)->defaults('destination', '/hesabim/guvenlik')->defaults('status', 302)->name('security.redirect');
            Route::get('/gizlilik/verilerim', [AccountController::class, 'export'])->name('privacy.export')->middleware('throttle:5,60');
            Route::post('/gizlilik/hesabi-sil', [AccountController::class, 'requestDeletion'])->name('privacy.delete');
        });
        Route::post('/gizlilik/silmeyi-iptal', [AccountController::class, 'cancelDeletion'])->name('privacy.cancel');
    });
    Route::post('/favoriler/{product}', [AccountController::class, 'toggleWishlist'])->name('wishlist.toggle')->whereNumber('product')
        ->middleware(['auth:customer', EnsureCustomerIsActive::class, 'throttle:60,1']);

    // Misafir sipariş takibi (numara + e-posta)
    Route::get('/siparis-takip', [OrderController::class, 'lookupForm'])->name('order.lookup');
    Route::post('/siparis-takip', [OrderController::class, 'lookup'])->name('order.lookup.submit')->middleware(['throttle:order-lookup', VerifyTurnstile::class]);
});

// Ödeme sağlayıcı dönüşleri — CSRF istisnası (bootstrap/app.php), imza doğrulaması zorunlu.
Route::post('/odeme/donus/{gateway}', [PaymentController::class, 'return'])->name('payments.return')->where('gateway', '[a-z_]+')->middleware('throttle:120,1');
Route::post('/odeme/bildirim/{gateway}', [PaymentController::class, 'notify'])->name('payments.notify')->where('gateway', '[a-z_]+')->middleware('throttle:120,1');
Route::get('/odeme/test/{payment}', [PaymentController::class, 'fake'])->name('payments.fake')->middleware('signed');
Route::get('/odeme/paytr/{payment}', [PaymentController::class, 'paytrFrame'])->name('payments.paytr.frame')->middleware('signed');
Route::get('/odeme/paytr/{payment}/{result}', [PaymentController::class, 'paytrBack'])->name('payments.paytr.back')->where('result', 'ok|fail')->middleware('signed');

// Yönetim: yazdırılabilir sipariş belgeleri (oturum + yetki kontrollü)
Route::middleware(['web', 'auth'])->prefix(trim((string) config('store.admin_path'), '/'))->group(function (): void {
    Route::get('/siparisler/{order}/yazdir/{type}', OrderPrintController::class)
        ->name('admin.orders.print')->where('type', 'summary|packing-slip');
    Route::get('/eposta-onizleme/{code}', MailPreviewController::class)->name('admin.mail.preview')->where('code', '[a-z._]+');
});

// CSP ihlal raporları (CSRF istisnası; sıkı hız sınırı)
Route::post('/csp-report', CspReportController::class)->name('csp.report')->middleware('throttle:20,1');

// Arama motorları ve ürün beslemesi (tema gerektirmez)
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('store.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('store.sitemap')->middleware('throttle:30,1');
Route::get('/besleme/google/{token}.xml', [SeoController::class, 'googleFeed'])->name('store.feed.google')->where('token', '[A-Za-z0-9]{16,64}')->middleware('throttle:30,1');

// Geliştirici için altyapı durumu (yalnızca canlı olmayan ortamlarda).
if (! app()->isProduction()) {
    Route::get('/durum', StatusController::class)->name('status');
}

// Kurulu temaların derlenmiş varlıkları (Faz 21.9)
Route::get('/tema-varlik/{theme}/{path}', ThemeAssetController::class)->name('theme.asset')
    ->where(['theme' => '[a-z][a-z0-9-]{1,31}', 'path' => '[A-Za-z0-9/_.-]+'])->middleware('throttle:300,1');

// Kurulum sihirbazı (Faz 20, K-087): yalnızca kurulmamış sitede ve tek kullanımlık belirteçle; kurulu sitede 404.
Route::middleware(['web', InstallerGate::class])->prefix('kurulum')->name('installer.')->group(function (): void {
    Route::get('/', [InstallerController::class, 'welcome'])->name('welcome');
    Route::post('/belirtec', [InstallerController::class, 'token'])->name('token');
    Route::get('/tamamlandi', [InstallerController::class, 'done'])->name('done');
    Route::get('/install.json', [InstallerController::class, 'config'])->name('config');
    Route::post('/calistir/{key}', [InstallerController::class, 'run'])->name('run')->where('key', '[a-z]+');
    Route::get('/{step}', [InstallerController::class, 'show'])->name('step')->where('step', '[a-z]+');
    Route::post('/{step}', [InstallerController::class, 'save'])->name('save')->where('step', '[a-z]+');
});

// Kurulum API'si (yapay zekâ / betik): Bearer belirteç, oturumsuz, JSON.
Route::middleware([InstallerApiGate::class, 'throttle:30,1'])->prefix('kurulum/api')->name('installer.api.')->group(function (): void {
    Route::get('/status', [InstallerApiController::class, 'status'])->name('status');
    Route::post('/check', [InstallerApiController::class, 'check'])->name('check');
    Route::post('/install', [InstallerApiController::class, 'install'])->name('install');
});
