<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Notification\Notifications\OrderCancelled;
use App\Domain\Notification\Notifications\OrderConfirmation;
use App\Domain\Notification\Notifications\OrderDelivered;
use App\Domain\Notification\Notifications\OrderNotification;
use App\Domain\Notification\Notifications\OrderShipped;
use App\Domain\Notification\Notifications\PaymentReceived;
use App\Domain\Order\Models\Order;
use App\Http\Controllers\Controller;
use App\Support\Auth\Permissions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\HtmlString;

/** Yönetici için e-posta önizlemesi (son sipariş verisiyle; gönderim yapmaz). */
class MailPreviewController extends Controller
{
    /** Sipariş verisiyle önizlenebilen bildirimler. */
    public const array CODES = ['order.placed', 'order.payment_received', 'order.shipped', 'order.delivered', 'order.cancelled'];

    public function __invoke(string $code): HtmlString
    {
        abort_unless(auth()->user()?->can(Permissions::ManageSettings->value), 403);
        abort_unless(in_array($code, self::CODES, true), 404);
        $order = Order::query()->latest('id')->first() ?? abort(404, 'Önizleme için en az bir sipariş gerekir.');

        $html = self::make($code, $order)->toMail(new AnonymousNotifiable)->render();

        return $html instanceof HtmlString ? $html : new HtmlString($html);
    }

    public static function make(string $code, Order $order): OrderNotification
    {
        return match ($code) {
            'order.placed' => new OrderConfirmation($order),
            'order.payment_received' => new PaymentReceived($order),
            'order.shipped' => new OrderShipped($order),
            'order.delivered' => new OrderDelivered($order),
            'order.cancelled' => new OrderCancelled($order),
            default => throw new \InvalidArgumentException("Önizlenemeyen bildirim: {$code}"),
        };
    }
}
