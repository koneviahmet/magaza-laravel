<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Order\Actions\CancelOrderAction;
use App\Domain\Order\Actions\Returns\ReturnActions;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\ReturnReason;
use App\Domain\Order\Exceptions\OrderException;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Payment\PaymentManager;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Payment\PaymentController;
use App\Http\Requests\Store\OrderLookupRequest;
use App\Http\Requests\Store\ReturnRequestForm;
use App\Settings\OrderSettings;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sipariş görüntüleme ve müşteri işlemleri (iptal, iade talebi, misafir takip).
 * Erişim: gizli bağlantı (access token) veya imzalı bağlantı; sayfayı açan tarayıcıya oturumda izin verilir.
 * Sipariş bulunamadığında ya da erişim yoksa hep 404 — var olduğu sızdırılmaz (IDOR).
 */
class OrderController extends Controller
{
    public function show(Request $request, string $number): View
    {
        $order = Order::query()->where('number', $number)
            ->with(['items', 'shippingAddress', 'billingAddress', 'agreements', 'payments', 'statusHistory', 'adjustments',
                'shipments.items.orderItem', 'returnRequests.items.orderItem',
                'notes' => fn ($q) => $q->where('is_customer_visible', true)])
            ->firstOrFail();

        $token = (string) ($request->query('t') ?? $request->session()->get("order_access.{$number}", ''));
        $signed = $request->routeIs('store.order.signed'); // 'signed' middleware doğruladı
        abort_unless($signed || $order->verifiesAccessToken($token) || $this->granted($request, $order), 404);

        // Bu tarayıcı siparişi görebildi: iptal/iade formları için oturumda izin tut.
        $request->session()->put("order_granted.{$order->number}", true);

        $seo = Seo::make(__('Sipariş :n', ['n' => $order->number]));
        $seo->noindex = true;
        $settings = resolve(OrderSettings::class);

        return view('theme::pages.order', [
            'order' => $order,
            'seo' => $seo,
            'token' => $token,
            'bankAccounts' => $order->payment_method === 'bank_transfer' ? BankAccount::query()->where('is_active', true)->orderBy('sort_order')->get() : collect(),
            'canPayByCard' => $order->payment_method === 'card' && resolve(PaymentManager::class)->isPayable($order) && $order->verifiesAccessToken($token),
            'canCancel' => $this->canCancel($order, $settings),
            'canReturn' => $this->canReturn($order, $settings),
            'returnable' => $this->returnable($order),
            'returnReasons' => ReturnReason::cases(),
        ]);
    }

    public function cancel(Request $request, CancelOrderAction $cancel, string $number): RedirectResponse
    {
        $order = $this->authorized($request, $number);
        abort_unless($this->canCancel($order, resolve(OrderSettings::class)), 403);

        try {
            $cancel->handle($order, Actor::customer($order->getAttribute('customer_id')), CancelReason::CustomerRequest,
                mb_substr(strip_tags((string) $request->input('note', '')), 0, 500) ?: null);
        } catch (OrderException $e) {
            return back()->with('order_error', $e->getMessage());
        }

        return back()->with('order_ok', __('Siparişiniz iptal edildi.'));
    }

    public function requestReturn(ReturnRequestForm $request, ReturnActions $returns, string $number): RedirectResponse
    {
        $order = $this->authorized($request, $number);
        abort_unless($this->canReturn($order, resolve(OrderSettings::class)), 403);

        try {
            $rma = $returns->request($order, array_map(intval(...), (array) $request->validated('items')),
                ReturnReason::from((string) $request->validated('reason')), $request->validated('note'),
                Actor::customer($order->getAttribute('customer_id')));
        } catch (OrderException $e) {
            return back()->withInput()->with('order_error', $e->getMessage());
        }

        return back()->with('order_ok', __('İade talebiniz alındı (:no). İnceleyip size e-posta ile döneceğiz.', ['no' => $rma->number]));
    }

    public function lookupForm(): View
    {
        $seo = Seo::make(__('Sipariş takibi'));
        $seo->noindex = true;

        return view('theme::pages.order-lookup', ['seo' => $seo]);
    }

    /** Misafir sipariş takibi: numara + e-posta eşleşirse imzalı bağlantıya yönlendirir. */
    public function lookup(OrderLookupRequest $request): RedirectResponse
    {
        $order = Order::query()->where('number', $request->validated('number'))->first();

        // Sabit hata mesajı; e-posta karşılaştırması sabit sürede.
        if ($order === null || ! hash_equals(mb_strtolower((string) $order->email), (string) $request->validated('email'))) {
            return back()->withInput($request->only('number'))->withErrors(['number' => __('Bu bilgilerle eşleşen bir sipariş bulunamadı.')]);
        }

        return redirect()->to(PaymentController::signedOrderUrl($order));
    }

    private function authorized(Request $request, string $number): Order
    {
        $order = Order::query()->where('number', $number)->firstOrFail();
        abort_unless($order->verifiesAccessToken((string) $request->input('t')) || $this->granted($request, $order), 404);

        return $order;
    }

    private function granted(Request $request, Order $order): bool
    {
        return $request->session()->get("order_granted.{$order->number}") === true;
    }

    private function canCancel(Order $order, OrderSettings $settings): bool
    {
        return $settings->customer_can_cancel && $order->status->canTransitionTo(OrderStatus::Cancelled, 'customer');
    }

    private function canReturn(Order $order, OrderSettings $settings): bool
    {
        return $settings->returns_enabled && $order->status === OrderStatus::Delivered && array_sum($this->returnable($order)) > 0;
    }

    /** @return array<int, int> order_item_id => iade edilebilir adet */
    private function returnable(Order $order): array
    {
        return resolve(ReturnActions::class)->returnable($order);
    }
}
