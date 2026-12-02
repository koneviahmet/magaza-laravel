@props(['price', 'listPrice' => null, 'discount' => 0, 'from' => false, 'size' => 'base'])
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-baseline gap-x-2']) }}>
    <span @class(['font-semibold', 'text-2xl' => $size === 'lg', 'text-accent' => $listPrice])>
        @if ($from)<span class="text-sm font-normal text-muted">{{ __('başlayan') }}</span>@endif
        {{ $price }}
    </span>
    @if ($listPrice)
        <span class="text-sm text-muted line-through"><span class="sr-only">{{ __('Eski fiyat:') }}</span>{{ $listPrice }}</span>
        @if ($discount > 0)<span class="rounded-button bg-accent-soft px-1.5 py-0.5 text-xs font-semibold text-accent">-%{{ $discount }}</span>@endif
    @endif
</div>
