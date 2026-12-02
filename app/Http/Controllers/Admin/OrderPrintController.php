<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Order\Models\Order;
use App\Http\Controllers\Controller;
use App\Settings\GeneralSettings;
use App\Settings\LegalSettings;
use App\Support\Auth\Permissions;
use Illuminate\Contracts\View\View;

/**
 * Yazdırılabilir sipariş özeti ve paketleme fişi (tarayıcıdan "PDF olarak kaydet").
 * Resmî fatura DEĞİLDİR; e-Arşiv/e-Fatura entegratörle ayrıca yapılacak.
 */
class OrderPrintController extends Controller
{
    public function __invoke(Order $order, string $type): View
    {
        abort_unless(auth()->user()?->can(Permissions::ViewOrders->value), 403);

        $order->load(['items', 'shippingAddress', 'billingAddress', 'adjustments']);

        return view('admin.print.order', [
            'order' => $order,
            'slip' => $type === 'packing-slip',
            'general' => resolve(GeneralSettings::class),
            'legal' => resolve(LegalSettings::class),
        ]);
    }
}
