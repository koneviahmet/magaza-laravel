@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
    <h1 class="font-heading text-3xl font-semibold tracking-tight">{{ __('Sepetim') }}</h1>
    <div class="mt-6">@include('theme::partials.flash')</div>

    @if ($totals === null || $totals->isEmpty())
        <div class="rounded-card border border-dashed border-border p-12 text-center">
            <p class="font-medium">{{ __('Sepetiniz boş.') }}</p>
            <a href="{{ route('store.search') }}" class="btn btn-primary mt-6">{{ __('Alışverişe başla') }}</a>
        </div>
    @else
        <div class="grid gap-10 lg:grid-cols-[1fr_20rem]">
            <ul class="divide-y divide-border border-y border-border">
                @foreach ($totals->lines as $line)
                    @php($product = $line->variant->product)
                    <li class="flex gap-4 py-5">
                        <a href="{{ $product ? route('store.product', $product->slug) : '#' }}" class="size-24 shrink-0 overflow-hidden rounded-card bg-surface">
                            @if ($product && ($img = $product->getFirstMediaUrl('gallery')))
                                <img src="{{ $img }}" alt="" class="size-full object-cover">
                            @else
                                <x-theme::placeholder-image class="size-full" />
                            @endif
                        </a>
                        <div class="flex flex-1 flex-col">
                            <div class="flex justify-between gap-4">
                                <div>
                                    <p class="font-medium">{{ $product?->getTranslation('name', app()->getLocale()) }}</p>
                                    @if ($line->variant->optionValues->isNotEmpty())<p class="text-sm text-muted">{{ $line->variant->optionLabel() }}</p>@endif
                                    <p class="mt-1 text-sm text-muted">{{ $line->unitPrice->format() }} @if ($line->unitListPrice)<span class="line-through">{{ $line->unitListPrice->format() }}</span>@endif</p>
                                </div>
                                <div class="text-right">
                                    @if ($line->discount)
                                        <p class="text-sm text-muted line-through">{{ $line->lineTotal->format() }}</p>
                                        <p class="font-semibold text-success">{{ $line->netTotal()->format() }}</p>
                                    @else
                                        <p class="font-semibold">{{ $line->lineTotal->format() }}</p>
                                    @endif
                                </div>
                            </div>
                            @foreach ($line->problems as $problem)
                                <p class="mt-2 text-sm text-danger">{{ $problem }}</p>
                            @endforeach
                            @if ($line->priceChanged && $line->isPurchasable())
                                <p class="mt-2 text-sm text-warning">{{ __('Bu ürünün fiyatı siz eklediğinizden beri değişti.') }}</p>
                            @endif
                            <div class="mt-auto flex items-center gap-3 pt-3">
                                <form method="post" action="{{ route('store.cart.update', $line->item->id) }}" class="flex items-center gap-2">
                                    @csrf @method('PATCH')
                                    <label for="qty-{{ $line->item->id }}" class="sr-only">{{ __('Adet') }}</label>
                                    <select id="qty-{{ $line->item->id }}" name="quantity" x-data @change="$el.form.submit()" class="rounded-button border border-border bg-background px-2 py-1 text-sm">
                                        @for ($i = 1; $i <= max(10, $line->quantity); $i++)
                                            <option value="{{ $i }}" @selected($i === $line->quantity)>{{ $i }}</option>
                                        @endfor
                                    </select>
                                    <noscript><button class="text-sm underline">{{ __('Güncelle') }}</button></noscript>
                                </form>
                                <form method="post" action="{{ route('store.cart.remove', $line->item->id) }}">
                                    @csrf @method('DELETE')
                                    <button class="text-sm text-muted underline hover:text-foreground">{{ __('Kaldır') }}</button>
                                </form>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <aside class="h-fit rounded-card bg-surface p-6">
                @hook('cart.before_totals', $totals)
                <h2 class="font-semibold">{{ __('Sipariş özeti') }}</h2>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between"><dt>{{ __('Ara toplam') }} ({{ $totals->itemCount }} {{ __('ürün') }})</dt><dd>{{ $totals->subtotal->format() }}</dd></div>
                    @foreach ($totals->adjustments as $adj)
                        <div class="flex justify-between text-success"><dt>{{ $adj['label'] }}@if ($adj['code']) <span class="font-mono text-xs">({{ $adj['code'] }})</span>@endif</dt>
                            <dd>{{ $adj['target'] === 'shipping' ? __('Ödeme adımında') : '−'.$adj['amount']->format() }}</dd></div>
                    @endforeach
                    <div class="flex justify-between text-muted"><dt>{{ __('Kargo') }}</dt><dd>{{ __('Ödeme adımında') }}</dd></div>
                    <div class="flex justify-between border-t border-border pt-3 text-base font-semibold"><dt>{{ __('Toplam') }}</dt><dd>{{ $totals->grandTotal->format() }}</dd></div>
                    <p class="text-xs text-muted">{{ __('KDV dahil') }}</p>
                </dl>
                @if ($totals->nextTier)
                    <p class="mt-4 rounded-card bg-accent-soft p-3 text-sm" role="status">
                        {{ __(':amount daha ekleyin, %:percent indirim kazanın.', ['amount' => $totals->nextTier['missing']->format(), 'percent' => $totals->nextTier['percent']]) }}
                        <span class="block text-xs text-muted">{{ $totals->nextTier['label'] }}</span>
                    </p>
                @endif
                {{-- Kupon --}}
                <div class="mt-5 border-t border-border pt-4">
                    @if ($totals->couponCode)
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <span>{{ __('Kupon') }}: <span class="font-mono font-medium">{{ $totals->couponCode }}</span></span>
                            <form method="post" action="{{ route('store.cart.coupon.remove') }}">@csrf @method('DELETE')<button class="underline">{{ __('Kaldır') }}</button></form>
                        </div>
                        @if ($totals->couponMessage)<p class="mt-2 text-xs text-warning">{{ $totals->couponMessage }}</p>@endif
                    @else
                        <form method="post" action="{{ route('store.cart.coupon') }}" class="flex gap-2">
                            @csrf
                            <label for="coupon" class="sr-only">{{ __('Kupon kodu') }}</label>
                            <input id="coupon" name="code" maxlength="32" autocomplete="off" placeholder="{{ __('Kupon kodu') }}" value="{{ old('code') }}"
                                   class="min-w-0 flex-1 rounded-button border border-border bg-background px-3 py-2 text-sm uppercase">
                            <button class="btn btn-outline">{{ __('Uygula') }}</button>
                        </form>
                        @error('code')<p class="mt-2 text-xs text-danger">{{ $message }}</p>@enderror
                    @endif
                </div>
                @if ($totals->hasProblems())
                    <p class="mt-4 text-sm text-danger">{{ __('Devam etmek için sorunlu ürünleri güncelleyin veya kaldırın.') }}</p>
                    <span class="btn btn-primary mt-4 w-full opacity-50" aria-disabled="true">{{ __('Ödemeye geç') }}</span>
                @else
                    <a href="{{ route('store.checkout') }}" class="btn btn-primary mt-6 w-full">{{ __('Ödemeye geç') }}</a>
                @endif
                <a href="{{ route('store.search') }}" class="mt-3 block text-center text-sm underline">{{ __('Alışverişe devam et') }}</a>
                @hook('cart.after_totals', $totals)
            </aside>
        </div>

        @if (($crossSell ?? []) !== [])
            <section class="mt-16">
                <h2 class="font-heading text-2xl font-semibold">{{ __('Bunlarla birlikte iyi gider') }}</h2>
                <x-theme::product-grid :products="$crossSell" class="mt-6" />
            </section>
        @endif
    @endif
</div>
@endsection
