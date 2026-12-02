<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Actions\HandlePaymentCallbackAction;
use App\Domain\Payment\Actions\InitiatePaymentAction;
use App\Domain\Payment\Drivers\FakeCardGateway;
use App\Domain\Payment\Drivers\PayTR\PayTRGateway;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\PaymentManager;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ödeme dönüşleri. Sağlayıcıdan gelen çapraz site POST'unda oturum çerezi gelmez;
 * müşteri imzalı bağlantıyla sipariş sayfasına döner. Sipariş durumu yalnızca
 * HandlePaymentCallbackAction (imza + tutar + idempotency) ile değişir.
 */
class PaymentController extends Controller
{
    /** Sipariş sayfasından "Kartla öde" / "Tekrar dene". */
    public function pay(Request $request, InitiatePaymentAction $initiate, string $number): RedirectResponse
    {
        $order = Order::query()->where('number', $number)->firstOrFail();
        abort_unless($order->verifiesAccessToken((string) $request->input('t')), 404);

        try {
            $result = $initiate->handle($order)['result'];
        } catch (PaymentException $e) {
            return back()->with('checkout_error', $e->getMessage());
        }

        return redirect()->away((string) $result->redirectUrl);
    }

    /** Tarayıcı dönüşü (sağlayıcı müşteriyi geri gönderir). */
    public function return(Request $request, HandlePaymentCallbackAction $handle, string $gateway): RedirectResponse
    {
        $outcome = $handle->handle($gateway, $request, 'browser_return');
        $payment = $outcome['payment'];

        if ($payment === null) {
            abort(400);
        }

        $order = $payment->order;
        $status = $outcome['result'] !== null && $outcome['result']->succeeded ? 'payment_ok' : 'payment_failed';

        return redirect()->to(self::signedOrderUrl($order))->with($status, true);
    }

    /** Sunucudan sunucuya bildirim. */
    public function notify(Request $request, HandlePaymentCallbackAction $handle, PaymentManager $payments, string $gateway): Response
    {
        $outcome = $handle->handle($gateway, $request, 'server_notification');

        if ($outcome['status'] === 'rejected' || $outcome['result'] === null) {
            return response('invalid', 400);
        }

        return $payments->driver($gateway)->callbackResponse($outcome['result']);
    }

    /** YALNIZCA YEREL/TEST: barındırılan ödeme sayfası taklidi (imzalı, süreli bağlantı). */
    public function fake(Request $request, string $payment): View
    {
        abort_if(app()->isProduction(), 404);

        $model = Payment::query()->where('uuid', $payment)->with('order')->firstOrFail();
        $amount = $model->amount->amount;

        return view('payments.fake', [
            'payment' => $model,
            'returnUrl' => route('payments.return', 'fake'),
            'success' => ['reference' => $model->reference, 'status' => 'success', 'amount' => $amount, 'signature' => FakeCardGateway::sign($model->reference, 'success', $amount)],
            'failure' => ['reference' => $model->reference, 'status' => 'failure', 'amount' => $amount, 'signature' => FakeCardGateway::sign($model->reference, 'failure', $amount)],
        ]);
    }

    /** PayTR iFrame sayfası (imzalı, süreli). Token sağlayıcıdan alınıp şifreli saklandı. */
    public function paytrFrame(string $payment): View
    {
        $model = Payment::query()->where('uuid', $payment)->where('gateway', 'paytr')->with('order')->firstOrFail();
        abort_if($model->status->isFinal() || blank($model->getAttribute('provider_token')), 410);

        return view('payments.paytr', [
            'payment' => $model,
            'iframeUrl' => PayTRGateway::IFRAME_URL.$model->getAttribute('provider_token'),
        ]);
    }

    /**
     * PayTR başarı/başarısız dönüşü: veri taşımaz (doküman). Sonucu bildirim belirler;
     * müşteri kısa bir "doğrulanıyor" ekranından imzalı sipariş sayfasına gider.
     */
    public function paytrBack(string $payment, string $result): View
    {
        $model = Payment::query()->where('uuid', $payment)->with('order')->firstOrFail();

        return view('payments.verifying', [
            'orderUrl' => self::signedOrderUrl($model->order),
            'failed' => $result === 'fail',
        ]);
    }

    public static function signedOrderUrl(Order $order): string
    {
        return URL::temporarySignedRoute('store.order.signed', now()->addDays(7), ['number' => $order->number]);
    }
}
