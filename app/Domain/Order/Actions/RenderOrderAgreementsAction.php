<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use App\Domain\Cart\Data\CartLine;
use App\Domain\Cart\Data\CartTotals;
use App\Domain\Checkout\Data\AddressData;
use App\Domain\Order\Models\LegalDocumentVersion;
use App\Settings\GeneralSettings;
use App\Settings\LegalSettings;

/**
 * Ön bilgilendirme formu ve mesafeli satış sözleşmesini siparişe göre üretir.
 * Onay adımındaki önizleme ve siparişe kaydedilen metin AYNI fonksiyondan çıkar.
 * Şablon Blade değildir: yalnızca {{anahtar}} değiştirilir, tüm değerler kaçırılır.
 */
final class RenderOrderAgreementsAction
{
    public const array TYPES = ['preliminary_information', 'distance_sales'];

    /**
     * @return list<array{type: string, title: string, html: string, hash: string, version_id: int|null}>
     */
    public function handle(CartTotals $totals, AddressData $shipping, ?AddressData $billing, string $email, ?string $orderNumber = null, ?string $shippingName = null, ?string $paymentName = null): array
    {
        $values = $this->values($totals, $shipping, $billing ?? $shipping, $email, $orderNumber, $shippingName, $paymentName);
        $result = [];

        foreach (self::TYPES as $type) {
            $doc = LegalDocumentVersion::latestPublished($type, app()->getLocale()) ?? LegalDocumentVersion::latestPublished($type, 'tr');
            $template = $doc->body_template ?? '<p>{{seller.name}} — {{order.items_table}}</p>';

            $html = preg_replace_callback('/\{\{\s*([a-z_.]+)\s*\}\}/', fn (array $m): string => $values[$m[1]] ?? '', $template) ?? '';

            $result[] = [
                'type' => $type,
                'title' => $doc->title ?? ($type === 'distance_sales' ? 'Mesafeli Satış Sözleşmesi' : 'Ön Bilgilendirme Formu'),
                'html' => $html,
                'hash' => hash('sha256', $html),
                'version_id' => $doc?->id,
            ];
        }

        return $result;
    }

    /** @return array<string, string> Tüm değerler HTML-kaçırılmış; yalnızca ürün tablosu sistemce üretilir. */
    private function values(CartTotals $totals, AddressData $shipping, AddressData $billing, string $email, ?string $orderNumber, ?string $shippingName, ?string $paymentName): array
    {
        $legal = resolve(LegalSettings::class);
        $general = resolve(GeneralSettings::class);

        $rows = implode('', array_map(fn (CartLine $l): string => '<tr><td>'.e((string) $l->variant->product?->getTranslation('name', app()->getLocale())).($l->variant->optionValues->isNotEmpty() ? ' ('.e($l->variant->optionLabel()).')' : '').'</td><td>'.$l->quantity.'</td><td>'.e($l->unitPrice->format()).'</td><td>'.e($l->lineTotal->format()).'</td></tr>', array_values(array_filter($totals->lines, fn (CartLine $l): bool => $l->isPurchasable()))));

        $table = '<table><thead><tr><th>Ürün</th><th>Adet</th><th>Birim fiyat (KDV dahil)</th><th>Tutar</th></tr></thead><tbody>'.$rows.'</tbody></table>';

        return [
            'seller.name' => e($legal->company_title ?: $general->store_name),
            'seller.address' => e($legal->address ?: (string) $general->address),
            'seller.phone' => e((string) $general->phone),
            'seller.email' => e((string) $general->email),
            'seller.mersis' => e((string) $legal->mersis_number),
            'seller.tax' => e(trim(($legal->tax_office ?? '').' '.($legal->tax_number ?? ''))),
            'seller.kep' => e((string) $legal->kep_address),
            'buyer.name' => e($billing->companyName ?: $billing->fullName()),
            'buyer.address' => e("{$shipping->addressLine}, {$shipping->districtName} / {$shipping->provinceName}"),
            'buyer.phone' => e($shipping->phone),
            'buyer.email' => e($email),
            'order.number' => e($orderNumber ?? '(sipariş onaylanınca verilecek)'),
            'order.date' => e(now()->translatedFormat('j F Y H:i')),
            'order.items_table' => $table,
            'order.subtotal' => e($totals->subtotal->format()),
            'order.shipping' => e($totals->shippingTotal->isZero() ? 'Ücretsiz' : $totals->shippingTotal->format()),
            'order.total' => e($totals->grandTotal->format()),
            'order.shipping_method' => e((string) $shippingName),
            'order.payment_method' => e((string) $paymentName),
        ];
    }
}
