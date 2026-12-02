@extends('theme::layouts.app')

@section('content')
@php
    /** @var \App\Domain\Order\Models\Order $order */
    $ship = $order->shippingAddress;
    $bill = $order->billingAddress;
@endphp
<div class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
    @hook('order.thank_you', $order->number)
    <div class="rounded-card bg-surface p-8 text-center">
        <p class="text-sm font-medium uppercase tracking-wide text-success">{{ $order->status === \App\Domain\Order\Enums\OrderStatus::PendingPayment || $order->status === \App\Domain\Order\Enums\OrderStatus::Confirmed ? __('Siparişiniz alındı') : __('Sipariş') }}</p>
        <h1 class="mt-2 font-heading text-3xl font-semibold">{{ $order->number }}</h1>
        <p class="mt-2 text-muted">{{ __('Sipariş özetini :email adresine göndereceğiz.', ['email' => $order->email]) }}</p>
        <p class="mt-4 inline-block rounded-button bg-accent-soft px-3 py-1 text-sm font-medium text-accent">{{ $order->status->getLabel() }}</p>
        @if ($order->reserved_until && $order->status === \App\Domain\Order\Enums\OrderStatus::PendingPayment)
            <p class="mt-3 text-sm text-muted">{{ __('Ürünleriniz :time saatine kadar sizin için ayrıldı.', ['time' => $order->reserved_until->timezone(config('app.timezone'))->format('H:i')]) }}</p>
        @endif
        <p class="mt-2 text-xs text-muted">{{ __('Bu sayfanın bağlantısını saklayın; siparişinizi buradan takip edebilirsiniz.') }}</p>
    </div>

    <div class="mt-6">@include('theme::partials.flash')</div>
    @if (session('order_ok'))
        <div role="status" class="mt-6 rounded-card border border-success bg-surface px-4 py-3 text-sm text-success">{{ session('order_ok') }}</div>
    @elseif (session('order_error'))
        <div role="alert" class="mt-6 rounded-card border border-danger bg-surface px-4 py-3 text-sm text-danger">{{ session('order_error') }}</div>
    @endif

    {{-- Durum zaman çizelgesi --}}
    @php
        $S = \App\Domain\Order\Enums\OrderStatus::class;
        $steps = [$S::PendingPayment, $S::Confirmed, $S::Preparing, $S::Shipped, $S::Delivered];
        $reached = $order->statusHistory->pluck('to_status')->push($order->status->value)->unique()->all();
        $closed = in_array($order->status, [$S::Cancelled, $S::Refunded], true);
    @endphp
    <section class="mt-8" aria-label="{{ __('Sipariş durumu') }}">
        @if ($closed)
            <p class="rounded-card border border-border p-4 text-sm"><span class="font-semibold">{{ $order->status->getLabel() }}</span>
                @if ($order->cancel_reason) — {{ $order->cancel_reason->getLabel() }}@endif</p>
        @else
            <ol class="grid grid-cols-5 gap-2 text-center text-xs">
                @foreach ($steps as $step)
                    @php($done = in_array($step->value, $reached, true))
                    <li class="flex flex-col items-center gap-2">
                        <span @class(['h-2 w-full rounded-full', 'bg-primary' => $done, 'bg-border' => ! $done])></span>
                        <span @class(['font-medium' => $order->status === $step, 'text-muted' => ! $done])>{{ $step->getLabel() }}</span>
                    </li>
                @endforeach
            </ol>
            @if ($order->status === $S::OnHold)
                <p class="mt-3 text-sm text-muted">{{ __('Siparişiniz kısa bir kontrolden geçiyor; gerekirse sizinle iletişime geçeceğiz.') }}</p>
            @endif
        @endif
    </section>

    {{-- Kargo --}}
    @if ($order->shipments->isNotEmpty())
        <section class="mt-8 rounded-card border border-border p-6">
            <h2 class="font-semibold">{{ __('Kargo') }}</h2>
            <ul class="mt-3 space-y-3 text-sm">
                @foreach ($order->shipments as $shipment)
                    <li>
                        <p><span class="font-medium">{{ $shipment->carrierLabel() }}</span> · {{ $shipment->shipped_at?->timezone(config('app.timezone'))->format('d.m.Y') }}
                            @if ($shipment->tracking_number) · {{ __('Takip no') }}:
                                @if ($shipment->tracking_url)<a href="{{ $shipment->tracking_url }}" target="_blank" rel="noopener noreferrer" class="underline">{{ $shipment->tracking_number }}</a>@else<span class="font-mono">{{ $shipment->tracking_number }}</span>@endif
                            @endif
                        </p>
                        <p class="text-muted">{{ $shipment->items->map(fn ($i) => $i->orderItem?->name.' ×'.$i->quantity)->implode(', ') }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Mağazadan notlar --}}
    @if ($order->notes->isNotEmpty())
        <section class="mt-8 rounded-card bg-surface p-6 text-sm">
            <h2 class="font-semibold">{{ __('Mağazadan mesaj') }}</h2>
            @foreach ($order->notes as $note)
                <p class="mt-2">{{ $note->body }} <span class="text-xs text-muted">· {{ $note->created_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</span></p>
            @endforeach
        </section>
    @endif

    {{-- İade talepleri --}}
    @if ($order->returnRequests->isNotEmpty())
        <section class="mt-8 rounded-card border border-border p-6 text-sm">
            <h2 class="font-semibold">{{ __('İade talepleri') }}</h2>
            @foreach ($order->returnRequests as $rma)
                <div class="mt-3">
                    <p><span class="font-medium">{{ $rma->number }}</span> · {{ $rma->status->getLabel() }}</p>
                    <p class="text-muted">{{ $rma->items->map(fn ($i) => $i->orderItem?->name.' ×'.$i->quantity)->implode(', ') }}</p>
                    @if ($rma->return_code)<p>{{ __('Kargo iade kodu') }}: <span class="font-mono">{{ $rma->return_code }}</span></p>@endif
                    @if ($rma->admin_note)<p class="text-muted">{{ $rma->admin_note }}</p>@endif
                </div>
            @endforeach
        </section>
    @endif
    @if (session('payment_ok'))
        <div role="status" class="mt-6 rounded-card border border-success bg-surface px-4 py-3 text-sm text-success">{{ __('Ödemeniz alındı, teşekkür ederiz!') }}</div>
    @elseif (session('payment_failed'))
        <div role="alert" class="mt-6 rounded-card border border-danger bg-surface px-4 py-3 text-sm text-danger">{{ __('Ödeme tamamlanamadı. Kart bilgilerinizi kontrol edip tekrar deneyebilirsiniz.') }}</div>
    @endif

    {{-- Ödeme bilgisi --}}
    @php($method = \App\Domain\Payment\Enums\PaymentMethod::tryFrom((string) $order->payment_method))
    <section class="mt-8 rounded-card border border-border p-6">
        <h2 class="font-semibold">{{ __('Ödeme') }}: {{ $method?->getLabel() }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('Durum') }}: {{ $order->payment_status->getLabel() }}</p>

        @if ($method === \App\Domain\Payment\Enums\PaymentMethod::BankTransfer && $order->payment_status !== \App\Domain\Order\Enums\PaymentStatus::Paid && $order->status !== \App\Domain\Order\Enums\OrderStatus::Cancelled)
            <p class="mt-4 text-sm">{{ __('Lütfen :amount tutarını aşağıdaki hesaplardan birine gönderin ve açıklamaya sipariş numaranızı (:no) yazın.', ['amount' => $order->grand_total->format(), 'no' => $order->number]) }}</p>
            <ul class="mt-4 space-y-3">
                @foreach ($bankAccounts as $account)
                    <li class="rounded-card bg-surface p-4 text-sm">
                        <p class="font-semibold">{{ $account->bank_name }}</p>
                        <p>{{ $account->account_holder }}</p>
                        <p class="mt-1 font-mono tracking-wide" x-data="{ copied: false }">
                            {{ $account->formattedIban() }}
                            <button type="button" class="ml-2 text-xs underline" @click="navigator.clipboard.writeText(@js($account->iban)); copied = true" x-text="copied ? @js(__('Kopyalandı')) : @js(__('Kopyala'))"></button>
                        </p>
                    </li>
                @endforeach
            </ul>
            @if ($order->reserved_until)
                <p class="mt-3 text-xs text-muted">{{ __('Ödeme :date tarihine kadar ulaşmazsa sipariş iptal edilir.', ['date' => $order->reserved_until->timezone(config('app.timezone'))->format('d.m.Y H:i')]) }}</p>
            @endif
        @elseif ($method === \App\Domain\Payment\Enums\PaymentMethod::CashOnDelivery)
            <p class="mt-4 text-sm">{{ __('Siparişiniz onaylandı. :amount tutarını teslimatta kargo görevlisine ödeyebilirsiniz.', ['amount' => $order->grand_total->format()]) }}</p>
        @endif

        @if ($canPayByCard)
            <form method="post" action="{{ route('store.order.pay', $order->number) }}" class="mt-4">
                @csrf
                <input type="hidden" name="t" value="{{ $token }}">
                <button class="btn btn-primary">{{ $order->payments->isEmpty() ? __('Kartla öde') : __('Ödemeyi tekrar dene') }}</button>
            </form>
        @endif
    </section>

    <section class="mt-10">
        <h2 class="font-semibold">{{ __('Ürünler') }}</h2>
        <ul class="mt-3 divide-y divide-border border-y border-border text-sm">
            @foreach ($order->items as $item)
                <li class="flex justify-between gap-4 py-3">
                    <span>{{ $item->name }}@if ($item->variant_label)<span class="text-muted"> · {{ $item->variant_label }}</span>@endif <span class="text-muted">×{{ $item->quantity }}</span></span>
                    <span>{{ $item->line_total->format() }}</span>
                </li>
            @endforeach
        </ul>
        <dl class="mt-4 space-y-1 text-sm">
            <div class="flex justify-between"><dt>{{ __('Ara toplam') }}</dt><dd>{{ $order->subtotal->format() }}</dd></div>
            @foreach ($order->adjustments as $adj)
                <div class="flex justify-between text-success"><dt>{{ $adj->label }}@if ($adj->coupon_code) ({{ $adj->coupon_code }})@endif</dt><dd>−{{ $adj->amount->format() }}</dd></div>
            @endforeach
            <div class="flex justify-between"><dt>{{ __('Kargo') }} ({{ $order->shipping_method_snapshot['name'] ?? '' }})</dt><dd>{{ $order->shipping_total->isZero() ? __('Ücretsiz') : $order->shipping_total->format() }}</dd></div>
            @unless ($order->gift_wrap_total->isZero())<div class="flex justify-between"><dt>{{ __('Hediye paketi') }}</dt><dd>{{ $order->gift_wrap_total->format() }}</dd></div>@endunless
            @unless ($order->payment_fee_total->isZero())<div class="flex justify-between"><dt>{{ __('Kapıda ödeme ücreti') }}</dt><dd>{{ $order->payment_fee_total->format() }}</dd></div>@endunless
            <div class="flex justify-between border-t border-border pt-2 text-base font-semibold"><dt>{{ __('Toplam') }}</dt><dd>{{ $order->grand_total->format() }}</dd></div>
            <div class="flex justify-between text-xs text-muted"><dt>{{ __('Dahil KDV') }}</dt><dd>{{ $order->vat_total->format() }}</dd></div>
        </dl>
    </section>

    <section class="mt-10 grid gap-6 text-sm sm:grid-cols-2">
        <div>
            <h2 class="font-semibold">{{ __('Teslimat adresi') }}</h2>
            <p class="mt-2 text-muted">{{ $ship?->fullName() }}<br>{{ $ship?->oneLine() }}<br>{{ $ship?->phone }}</p>
        </div>
        <div>
            <h2 class="font-semibold">{{ __('Fatura') }}</h2>
            <p class="mt-2 text-muted">
                @if ($bill?->billing_type === 'corporate'){{ $bill->company_name }}<br>{{ $bill->tax_office }} / {{ $bill->tax_number }}<br>@else{{ $bill?->fullName() }}<br>@endif
                {{ $bill?->oneLine() }}
            </p>
        </div>
    </section>

    <section class="mt-10">
        <h2 class="font-semibold">{{ __('Sözleşmeler') }}</h2>
        @foreach ($order->agreements as $agreement)
            <details class="mt-3 rounded-card border border-border p-4">
                <summary class="cursor-pointer text-sm font-medium">{{ $agreement->title }} — {{ __('onay') }}: {{ $agreement->accepted_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</summary>
                <div class="mt-4">@include('theme::partials.agreement', ['html' => $agreement->content_html])</div>
            </details>
        @endforeach
    </section>

    @if ($canReturn)
        <section class="mt-10 rounded-card border border-border p-6" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="font-semibold">{{ __('İade talebi') }}</h2>
                    @if ($order->return_window_ends_at)
                        <p class="mt-1 text-sm text-muted">{{ __('Cayma hakkınızı :date tarihine kadar kullanabilirsiniz.', ['date' => $order->return_window_ends_at->timezone(config('app.timezone'))->format('d.m.Y')]) }}</p>
                    @endif
                </div>
                <button type="button" class="btn btn-outline" @click="open = !open" x-show="!open">{{ __('İade talebi oluştur') }}</button>
            </div>
            <form method="post" action="{{ route('store.order.return', $order->number) }}" class="mt-4 space-y-4 text-sm" x-show="open" x-cloak>
                @csrf
                <input type="hidden" name="t" value="{{ $token }}">
                @foreach ($order->items as $item)
                    @continue(($returnable[$item->id] ?? 0) < 1)
                    <label class="flex items-center justify-between gap-4">
                        <span>{{ $item->name }}@if ($item->variant_label)<span class="text-muted"> · {{ $item->variant_label }}</span>@endif</span>
                        <select name="items[{{ $item->id }}]" class="rounded-button border border-border bg-background px-2 py-1">
                            @for ($q = 0; $q <= $returnable[$item->id]; $q++)<option value="{{ $q }}" @selected((int) old("items.{$item->id}") === $q)>{{ $q }}</option>@endfor
                        </select>
                    </label>
                @endforeach
                @error('items')<p class="text-danger">{{ $message }}</p>@enderror
                <label class="block">
                    <span class="font-medium">{{ __('Sebep') }}</span>
                    <select name="reason" required class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                        @foreach ($returnReasons as $reason)<option value="{{ $reason->value }}" @selected(old('reason') === $reason->value)>{{ __($reason->getLabel()) }}</option>@endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="font-medium">{{ __('Açıklama (isteğe bağlı)') }}</span>
                    <textarea name="note" rows="3" maxlength="1000" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">{{ old('note') }}</textarea>
                </label>
                <button class="btn btn-primary">{{ __('Talebi gönder') }}</button>
            </form>
        </section>
    @endif

    @if ($canCancel)
        <form method="post" action="{{ route('store.order.cancel', $order->number) }}" class="mt-10 text-center"
              x-data @submit="if (!confirm(@js(__('Siparişi iptal etmek istediğinize emin misiniz?')))) $event.preventDefault()">
            @csrf
            <input type="hidden" name="t" value="{{ $token }}">
            <button class="text-sm text-danger underline">{{ __('Siparişi iptal et') }}</button>
        </form>
    @endif

    <div class="mt-10 text-center"><a href="{{ route('store.home') }}" class="btn btn-outline">{{ __('Alışverişe devam et') }}</a></div>
</div>
@endsection
