@props(['product'])
{{-- $product: App\View\Data\ProductCard --}}
<article class="group relative flex flex-col">
    <a href="{{ $product->url }}" class="relative block aspect-square overflow-hidden rounded-card bg-surface">
        @if ($product->image)
            <picture>
                @if ($product->image->cardSrcsetAvif)<source type="image/avif" srcset="{{ $product->image->cardSrcsetAvif }}" sizes="(min-width: 1024px) 22vw, (min-width: 640px) 30vw, 46vw">@endif
                <img src="{{ $product->image->thumb }}" alt="{{ $product->image->alt }}" loading="lazy" decoding="async" width="400" height="400"
                    @if ($product->image->cardSrcset) srcset="{{ $product->image->cardSrcset }}" sizes="(min-width: 1024px) 22vw, (min-width: 640px) 30vw, 46vw" @endif
                    class="size-full object-cover transition duration-300 group-hover:scale-105">
            </picture>
        @else
            <x-theme::placeholder-image class="size-full" />
        @endif
        @if ($product->badges !== [])
            <div class="absolute left-2 top-2 flex flex-col items-start gap-1">
                @foreach (array_slice($product->badges, 0, 2) as $badge)
                    <span class="rounded-button px-2 py-0.5 text-xs font-semibold text-white" style="background-color: {{ $badge['color'] }}">{{ $badge['name'] }}</span>
                @endforeach
            </div>
        @endif
        @if (! $product->inStock)
            <span class="absolute inset-x-0 bottom-0 bg-black/60 py-1 text-center text-xs font-medium text-white">{{ __('Tükendi') }}</span>
        @elseif ($product->backorder)
            <span class="absolute inset-x-0 bottom-0 bg-black/60 py-1 text-center text-xs font-medium text-white">{{ __('Ön sipariş') }}</span>
        @endif
    </a>
    <div class="mt-3 flex flex-1 flex-col gap-1">
        <h3 class="text-sm font-medium leading-snug">
            <a href="{{ $product->url }}" class="hover:underline">{{ $product->name }}</a>
        </h3>
        @if ($product->rating)
            <p class="text-xs text-muted"><span class="text-accent" aria-hidden="true">★</span> {{ number_format($product->rating, 1, ',', '') }} <span>({{ $product->reviewsCount }})</span></p>
        @endif
@if ($product->campaign)
            <p class="text-xs font-semibold text-accent">{{ $product->campaign['label'] }}</p>
        @endif
        <x-theme::price :price="$product->price" :list-price="$product->listPrice" :discount="$product->discountPercent" :from="$product->priceFrom" class="mt-auto pt-1" />
    </div>
</article>
