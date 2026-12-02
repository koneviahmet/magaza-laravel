@props(['product'])
{{-- Zarif: ortalanmış, serif başlıklı, ince çerçeveli kart. Veri: App\View\Data\ProductCard --}}
<article class="group flex flex-col text-center">
    <a href="{{ $product->url }}" class="relative block aspect-[4/5] overflow-hidden border border-border bg-surface">
        @if ($product->image)
            <picture>
                @if ($product->image->cardSrcsetAvif)<source type="image/avif" srcset="{{ $product->image->cardSrcsetAvif }}" sizes="(min-width: 1024px) 22vw, (min-width: 640px) 30vw, 46vw">@endif
                <img src="{{ $product->image->thumb }}" alt="{{ $product->image->alt }}" loading="lazy" decoding="async" width="400" height="500"
                    @if ($product->image->cardSrcset) srcset="{{ $product->image->cardSrcset }}" sizes="(min-width: 1024px) 22vw, (min-width: 640px) 30vw, 46vw" @endif
                    class="size-full object-cover transition duration-500 group-hover:scale-[1.03]">
            </picture>
        @else
            <x-theme::placeholder-image class="size-full" />
        @endif
        @if ($product->badges !== [])
            <span class="absolute left-3 top-3 bg-background/90 px-2 py-0.5 text-[11px] uppercase tracking-[0.15em] text-accent">{{ $product->badges[0]['name'] }}</span>
        @endif
        @if (! $product->inStock)
            <span class="absolute inset-x-0 bottom-0 bg-foreground/70 py-1 text-xs uppercase tracking-widest text-background">{{ __('Tükendi') }}</span>
        @endif
    </a>
    <h3 class="mt-4 font-heading text-xl leading-tight">
        <a href="{{ $product->url }}" class="hover:text-accent">{{ $product->name }}</a>
    </h3>
    @if ($product->campaign)
        <p class="mt-1 text-center text-[11px] uppercase tracking-[0.15em] text-accent">{{ $product->campaign['label'] }}</p>
    @endif
    <x-theme::price :price="$product->price" :list-price="$product->listPrice" :discount="$product->discountPercent" :from="$product->priceFrom" class="mt-2 justify-center text-sm" />
</article>
