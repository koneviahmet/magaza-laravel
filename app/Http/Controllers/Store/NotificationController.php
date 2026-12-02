<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Cart\CartResolver;
use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Actions\StockAlertActions;
use App\Domain\Notification\Models\StockAlert;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\StockAlertRequest;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Stok alarmı ve e-postadan sepete dönüş. */
class NotificationController extends Controller
{
    public function subscribeStockAlert(StockAlertRequest $request, StockAlertActions $alerts): RedirectResponse
    {
        $variant = ProductVariant::query()->whereKey($request->integer('variant_id'))->whereHas('product', fn ($q) => $q->published())->firstOrFail();
        $customer = $request->user('customer');
        $verified = $customer instanceof Customer && $customer->hasVerifiedEmail() && mb_strtolower($customer->email) === mb_strtolower((string) $request->validated('email'));

        if (! $request->filled('website')) {
            $alerts->subscribe($variant, (string) $request->validated('email'), $customer?->getKey(), $verified);
        }

        return back()->with('stock_alert_ok', $verified
            ? __('Ürün stoğa girdiğinde size e-posta göndereceğiz.')
            : __('Onay bağlantısı gönderdik. Onayladıktan sonra ürün stoğa girince size haber vereceğiz.'));
    }

    public function confirmStockAlert(StockAlertActions $alerts, StockAlert $alert): View
    {
        $alerts->confirm($alert);
        $seo = Seo::make(__('Talebiniz onaylandı'));
        $seo->noindex = true;

        return view('theme::pages.notice', ['title' => __('Talebiniz onaylandı'), 'text' => __('Ürün stoğa girdiğinde size bir kez e-posta göndereceğiz.'), 'seo' => $seo]);
    }

    public function restoreCart(CartResolver $carts, Cart $cart): RedirectResponse
    {
        if ($cart->status !== CartStatus::Active) {
            return to_route('store.cart')->with('cart_error', __('Bu sepet artık geçerli değil.'));
        }

        $carts->adopt($cart);

        return to_route('store.cart')->with('cart_status', __('Sepetiniz geri yüklendi.'));
    }
}
