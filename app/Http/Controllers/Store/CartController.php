<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Cart\Actions\CartActions;
use App\Domain\Cart\CartPricer;
use App\Domain\Cart\CartResolver;
use App\Domain\Cart\Exceptions\CartException;
use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\ProductRecommendations;
use App\Domain\Promotion\Actions\ApplyCouponAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\CouponRequest;
use App\View\Data\ProductCard;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(CartResolver $carts, CartPricer $pricer, ProductRecommendations $recommendations): View
    {
        $cart = $carts->current();
        $seo = Seo::make(__('Sepetim'));
        $seo->noindex = true;

        $crossSell = $cart instanceof Cart
            ? $recommendations->crossSellForVariants(array_values($cart->items()->pluck('product_variant_id')->map(intval(...))->all()))
            : collect();

        return view('theme::pages.cart', [
            'totals' => $cart instanceof Cart ? $pricer->price($cart) : null,
            'crossSell' => $crossSell->map(fn (Product $p): ProductCard => ProductCard::fromProduct($p))->all(),
            'seo' => $seo,
        ]);
    }

    public function add(Request $request, CartResolver $carts, CartActions $actions): RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        try {
            $actions->add($carts->currentOrCreate(), (int) $data['variant_id'], (int) ($data['quantity'] ?? 1));
        } catch (CartException $e) {
            return back()->with('cart_error', $e->getMessage());
        }

        return to_route('store.cart')->with('cart_status', __('Ürün sepetinize eklendi.'));
    }

    public function update(Request $request, CartResolver $carts, CartActions $actions, int $item): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:99']]);
        $cart = $carts->current() ?? abort(404);

        try {
            $actions->update($cart, $item, (int) $data['quantity']);
        } catch (CartException $e) {
            return back()->with('cart_error', $e->getMessage());
        }

        return back()->with('cart_status', __('Sepet güncellendi.'));
    }

    public function remove(CartResolver $carts, CartActions $actions, int $item): RedirectResponse
    {
        $cart = $carts->current() ?? abort(404);
        $actions->remove($cart, $item);

        return back()->with('cart_status', __('Ürün sepetten çıkarıldı.'));
    }

    /** Kupon uygula. Deneme sınırı: `coupon` sınırlayıcısı (kaba kuvvet tahminine karşı). */
    public function applyCoupon(CouponRequest $request, CartResolver $carts, ApplyCouponAction $apply): RedirectResponse
    {
        $cart = $carts->current() ?? abort(404);

        if (! $apply->handle($cart, (string) $request->validated('code'))) {
            return back()->withInput()->withErrors(['code' => __('Kupon geçersiz veya süresi dolmuş.')]);
        }

        return back()->with('cart_status', __('Kupon eklendi.'));
    }

    public function removeCoupon(CartResolver $carts, ApplyCouponAction $apply): RedirectResponse
    {
        $apply->remove($carts->current() ?? abort(404));

        return back()->with('cart_status', __('Kupon kaldırıldı.'));
    }
}
