<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8"><meta name="robots" content="noindex">
    <title>{{ $slip ? 'Paketleme fişi' : 'Sipariş özeti' }} — {{ $order->number }}</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        body { font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #111; margin: 2rem; font-size: 13px; }
        h1 { font-size: 20px; margin: 0; } .muted { color: #666; } table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { border-bottom: 1px solid #ddd; padding: .45rem .3rem; text-align: left; vertical-align: top; } th { font-size: 11px; text-transform: uppercase; color: #555; }
        .right { text-align: right; } .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1.5rem; }
        .box { border: 1px solid #ddd; padding: .8rem; border-radius: 4px; } .note { margin-top: 1.5rem; font-size: 11px; color: #666; }
        .check { width: 18px; height: 18px; border: 1.5px solid #333; display: inline-block; }
        @media print { .noprint { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <p class="noprint"><button type="button" id="print-button">Yazdır / PDF olarak kaydet</button></p>
    <div style="display:flex;justify-content:space-between;align-items:flex-start">
        <div>
            <h1>{{ $slip ? 'Paketleme fişi' : 'Sipariş özeti' }}</h1>
            <p class="muted">{{ $order->number }} · {{ $order->placed_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</p>
        </div>
        <div class="right">
            <strong>{{ $legal->company_title ?: $general->store_name }}</strong><br>
            <span class="muted">{{ $legal->address ?: $general->address }}</span>
        </div>
    </div>

    <div class="grid">
        <div class="box">
            <strong>Teslimat</strong><br>
            {{ $order->shippingAddress?->fullName() }}<br>{{ $order->shippingAddress?->oneLine() }}<br>{{ $order->shippingAddress?->phone }}
        </div>
        <div class="box">
            <strong>Fatura</strong><br>
            @if ($order->billingAddress?->billing_type === 'corporate')
                {{ $order->billingAddress->company_name }}<br>{{ $order->billingAddress->tax_office }} / {{ $order->billingAddress->tax_number }}<br>
            @else
                {{ $order->billingAddress?->fullName() }}<br>
            @endif
            {{ $order->billingAddress?->oneLine() }}
        </div>
    </div>

    <table>
        <thead><tr>@if ($slip)<th></th>@endif<th>Ürün</th><th>SKU</th><th class="right">Adet</th>@unless ($slip)<th class="right">Birim</th><th class="right">KDV</th><th class="right">Tutar</th>@endunless</tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr>
                @if ($slip)<td><span class="check"></span></td>@endif
                <td>{{ $item->name }}@if ($item->variant_label)<br><span class="muted">{{ $item->variant_label }}</span>@endif</td>
                <td>{{ $item->sku }}</td>
                <td class="right">{{ $item->quantity }}</td>
                @unless ($slip)
                    <td class="right">{{ $item->unit_price->format() }}</td>
                    <td class="right">%{{ $item->vat_rate }}</td>
                    <td class="right">{{ $item->line_total->format() }}</td>
                @endunless
            </tr>
        @endforeach
        </tbody>
    </table>

    @unless ($slip)
        <table style="width:50%;margin-left:auto">
            <tr><td>Ara toplam</td><td class="right">{{ $order->subtotal->format() }}</td></tr>
            @foreach ($order->adjustments as $adj)<tr><td>{{ $adj->label }}@if ($adj->coupon_code) ({{ $adj->coupon_code }})@endif</td><td class="right">−{{ $adj->amount->format() }}</td></tr>@endforeach
            <tr><td>Kargo</td><td class="right">{{ $order->shipping_total->isZero() ? 'Ücretsiz' : $order->shipping_total->format() }}</td></tr>
            @unless ($order->gift_wrap_total->isZero())<tr><td>Hediye paketi</td><td class="right">{{ $order->gift_wrap_total->format() }}</td></tr>@endunless
            @unless ($order->payment_fee_total->isZero())<tr><td>Kapıda ödeme ücreti</td><td class="right">{{ $order->payment_fee_total->format() }}</td></tr>@endunless
            @foreach ($order->vat_breakdown as $row)
                <tr class="muted"><td>KDV %{{ $row['rate'] }} (matrah {{ \App\Domain\Shared\ValueObjects\Money::of($row['base'], $order->getAttribute('currency'))->format() }})</td><td class="right">{{ \App\Domain\Shared\ValueObjects\Money::of($row['vat'], $order->getAttribute('currency'))->format() }}</td></tr>
            @endforeach
            <tr><th>Genel toplam (KDV dahil)</th><th class="right">{{ $order->grand_total->format() }}</th></tr>
        </table>
        <p class="note">Bu belge sipariş özetidir, resmî fatura değildir.</p>
    @else
        @if ($order->gift_wrap)<p><strong>🎁 Hediye paketi</strong>@if ($order->gift_message) — Not: “{{ $order->gift_message }}”@endif</p>@endif
        @if ($order->customer_note)<p><strong>Müşteri notu:</strong> {{ $order->customer_note }}</p>@endif
    @endunless
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.getElementById('print-button').addEventListener('click', () => window.print());</script>
</body>
</html>
