<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customer\Actions\AccountDeletionActions;
use App\Domain\Customer\Actions\ExportCustomerDataAction;
use App\Domain\Customer\Actions\ToggleWishlistAction;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Http\Controllers\Controller;
use App\Settings\CustomerSettings;
use App\View\Data\ProductCard;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Hesabım: özet, siparişler, favoriler, bilgiler, gizlilik (veri indirme / hesap silme). */
class AccountController extends Controller
{
    public function dashboard(Request $request): View
    {
        $customer = $this->customer();

        return view('theme::account.dashboard', [
            'customer' => $customer,
            'recentOrders' => $customer->hasVerifiedEmail() ? $customer->orders()->latest('id')->limit(3)->get() : collect(),
            'addressCount' => $customer->addresses()->count(),
            'wishlistCount' => $customer->wishlist()->count(),
            'seo' => $this->seo(__('Hesabım')),
        ]);
    }

    public function orders(Request $request): View
    {
        return view('theme::account.orders', [
            'orders' => $this->customer()->orders()->withCount('items')->latest('id')->paginate(10),
            'seo' => $this->seo(__('Siparişlerim')),
        ]);
    }

    /** Kendi siparişi → bu oturuma erişim izni verilip sipariş sayfasına gidilir. Başkasının siparişi → 404. */
    public function order(Request $request, string $number): RedirectResponse
    {
        $order = $this->customer()->orders()->where('number', $number)->firstOrFail();
        $request->session()->put("order_granted.{$order->number}", true);

        return to_route('store.order', $order->number);
    }

    public function wishlist(Request $request): View
    {
        $items = $this->customer()->wishlist()->with('product')->latest('id')->get();
        $products = $items->pluck('product')->filter();

        return view('theme::account.wishlist', [
            'cards' => Product::query()->published()->whereIn('id', $products->pluck('id'))->with(['media', 'badges', 'defaultVariant'])->get()
                ->map(fn (Product $p): ProductCard => ProductCard::fromProduct($p))->all(),
            'unavailable' => $products->reject(fn (Product $p): bool => $p->isPublished())->values(),
            'seo' => $this->seo(__('Favorilerim')),
        ]);
    }

    public function toggleWishlist(Request $request, ToggleWishlistAction $toggle, int $product): RedirectResponse
    {
        $model = Product::query()->published()->findOrFail($product);

        try {
            $added = $toggle->handle($this->customer(), $model);
        } catch (\DomainException $e) {
            return back()->with('account_error', $e->getMessage());
        }

        return back()->with('account_status', $added ? __('Favorilere eklendi.') : __('Favorilerden çıkarıldı.'));
    }

    public function profile(Request $request): View
    {
        return view('theme::account.profile', ['customer' => $this->customer(), 'seo' => $this->seo(__('Bilgilerim'))]);
    }

    public function privacy(Request $request, AccountDeletionActions $deletion): View
    {
        $customer = $this->customer();

        return view('theme::account.privacy', [
            'customer' => $customer,
            'blockingOrders' => $deletion->blockingOrders($customer),
            'graceDays' => resolve(CustomerSettings::class)->deletion_grace_days,
            'seo' => $this->seo(__('Gizlilik ve verilerim')),
        ]);
    }

    /**
     * İki adımlı doğrulama (19.10). Kurtarma kodları yalnızca onaydan/yenilemeden hemen sonra bir kez gösterilir.
     * Kurulum anahtarı ve QR yalnızca onay bekleyen kurulumda; sayfa şifre onayının arkasında.
     */
    public function security(Request $request): View
    {
        $customer = $this->customer();
        $pending = $customer->two_factor_secret !== null && $customer->two_factor_confirmed_at === null;
        $showCodes = in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true);

        return view('theme::account.security', [
            'enabled' => $customer->hasEnabledTwoFactorAuthentication(),
            'pending' => $pending,
            'qrSvg' => $pending ? $customer->twoFactorQrCodeSvg() : null,
            'secretKey' => $pending ? trim(chunk_split((string) decrypt($customer->two_factor_secret), 4, ' ')) : null,
            'recoveryCodes' => $showCodes && $customer->hasEnabledTwoFactorAuthentication() ? $customer->recoveryCodes() : [],
            'status' => session('status'),
            'seo' => $this->seo(__('Hesap güvenliği')),
        ]);
    }

    public function export(Request $request, ExportCustomerDataAction $export): Response
    {
        $json = json_encode($export->handle($this->customer()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="verilerim-'.now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function requestDeletion(Request $request, AccountDeletionActions $deletion): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => __('Silme işlemini onaylamanız gerekir.')]);

        try {
            $deletion->request($this->customer());
        } catch (\DomainException $e) {
            return back()->with('account_error', $e->getMessage());
        }

        return to_route('store.account.privacy')->with('account_status', __('Hesap silme talebiniz alındı. Bekleme süresi içinde giriş yapıp iptal edebilirsiniz.'));
    }

    public function cancelDeletion(Request $request, AccountDeletionActions $deletion): RedirectResponse
    {
        $deletion->cancel($this->customer());

        return to_route('store.account.dashboard')->with('account_status', __('Hesap silme talebiniz iptal edildi.'));
    }

    private function customer(): Customer
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer && $customer->status !== CustomerStatus::Anonymized, 403);

        return $customer;
    }

    private function seo(string $title): Seo
    {
        $seo = Seo::make($title);
        $seo->noindex = true;

        return $seo;
    }
}
