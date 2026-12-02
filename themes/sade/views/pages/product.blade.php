@extends('theme::layouts.app')

@section('content')
@php
    /** @var \App\View\Data\ProductPage $product */
    $card = $product->card;
@endphp
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
    @include('theme::partials.breadcrumb', ['items' => [...$product->breadcrumb, ['name' => $card->name, 'url' => $card->url]]])
    <div class="mt-4">@include('theme::partials.flash')</div>

    <div class="mt-6 grid gap-10 lg:grid-cols-2"
         x-data="variantPicker(@js($product->variants), @js($product->axes), {{ $product->defaultVariantId }})">

        {{-- Galeri: üzerine gelince yakınlaştırma (masaüstü), tıklayınca tam ekran (19.9) --}}
        <div x-data="productGallery(@js(array_map(fn ($i) => ['url' => $i->url, 'alt' => $i->alt], $product->images)))" @keydown.window="key($event)">
            <div class="relative aspect-square overflow-hidden rounded-card bg-surface">
                @forelse ($product->images as $i => $image)
                    <button type="button" data-gallery-main x-show="active === {{ $i }}" @if ($i > 0) x-cloak @endif
                            @click="openViewer($event)" @mousemove="move($event)" @mouseleave="leave()"
                            class="block size-full cursor-zoom-in overflow-hidden" aria-label="{{ __('Görseli büyüt: :alt', ['alt' => $image->alt]) }}">
                        <picture>
                            @if ($image->mainSrcsetAvif)<source type="image/avif" srcset="{{ $image->mainSrcsetAvif }}" sizes="(min-width: 1024px) 45vw, 100vw">@endif
                            <img src="{{ $image->url }}" alt="{{ $image->alt }}" width="800" height="800"
                                 @if ($image->mainSrcset) srcset="{{ $image->mainSrcset }}" sizes="(min-width: 1024px) 45vw, 100vw" @endif
                                 @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async"
                                 :style="zoom && active === {{ $i }} ? `transform: scale(2); transform-origin: ${origin}` : ''"
                                 class="size-full object-cover motion-safe:transition-transform motion-safe:duration-200">
                        </picture>
                    </button>
                @empty
                    <x-theme::placeholder-image class="size-full" />
                @endforelse
                @if (count($product->images) > 0)
                    <span class="pointer-events-none absolute bottom-3 right-3 rounded-full bg-background/80 p-2 shadow" aria-hidden="true">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607ZM10.5 7.5v6m3-3h-6" /></svg>
                    </span>
                @endif
            </div>
            @if (count($product->images) > 1)
                <div class="mt-3 grid grid-cols-5 gap-2">
                    @foreach ($product->images as $i => $image)
                        <button type="button" @click="show({{ $i }})" :class="active === {{ $i }} ? 'ring-2 ring-[var(--color-primary)]' : ''"
                                :aria-current="active === {{ $i }} ? 'true' : 'false'"
                                class="aspect-square overflow-hidden rounded-button bg-surface" aria-label="{{ __('Görsel :n', ['n' => $i + 1]) }}">
                            <img src="{{ $image->thumb }}" alt="" loading="lazy" decoding="async" width="400" height="400" class="size-full object-cover">
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- Tam ekran görüntüleyici --}}
            <template x-teleport="body">
                <div x-show="open" x-cloak x-ref="viewer" role="dialog" aria-modal="true" aria-label="{{ __('Ürün görselleri') }}"
                     class="fixed inset-0 z-[60] flex flex-col bg-black text-white"
                     @touchstart.passive="touchStart($event)" @touchend.passive="touchEnd($event)">
                    <div class="flex items-center justify-between p-4 text-sm">
                        <span aria-live="polite"><span x-text="active + 1"></span> / <span x-text="images.length"></span></span>
                        <button type="button" x-ref="close" @click="closeViewer()" class="rounded-full p-2 hover:bg-white/10" aria-label="{{ __('Kapat') }}">
                            <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </button>
                    </div>
                    <div class="relative flex min-h-0 flex-1 items-center justify-center px-4 pb-6" @click.self="closeViewer()">
                        <template x-for="(image, i) in images" :key="i">
                            <img x-show="active === i" :src="image.url" :alt="image.alt" class="max-h-full max-w-full select-none object-contain" draggable="false">
                        </template>
                        <template x-if="images.length > 1">
                            <div>
                                <button type="button" @click="prev()" class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 hover:bg-white/20" aria-label="{{ __('Önceki görsel') }}">
                                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                                </button>
                                <button type="button" @click="next()" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 hover:bg-white/20" aria-label="{{ __('Sonraki görsel') }}">
                                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        {{-- Bilgi --}}
        <div>
            @if ($product->brand)<p class="text-sm uppercase tracking-wide text-muted">{{ $product->brand }}</p>@endif
            @hook('product.before_title', $product)
            <h1 class="mt-1 font-heading text-3xl font-semibold tracking-tight">{{ $card->name }}</h1>

            @if ($card->badges !== [])
                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($card->badges as $badge)
                        <span class="rounded-button px-2 py-0.5 text-xs font-semibold text-white" style="background-color: {{ $badge['color'] }}">{{ $badge['name'] }}</span>
                    @endforeach
                </div>
            @endif

            @if ($card->rating)
                <p class="mt-2 text-sm"><span class="text-accent" aria-hidden="true">★★★★★</span> {{ number_format($card->rating, 1, ',', '') }} · <a href="#yorumlar" class="underline">{{ trans_choice(':count yorum|:count yorum', $card->reviewsCount, ['count' => $card->reviewsCount]) }}</a></p>
            @endif

            {{-- Fiyat: seçili varyanta göre --}}
            <div class="mt-5 flex flex-wrap items-baseline gap-x-3" aria-live="polite">
                <span class="text-3xl font-semibold" :class="current.listPrice ? 'text-accent' : ''" x-text="current.price">{{ $card->price }}</span>
                <template x-if="current.listPrice">
                    <span class="flex items-baseline gap-2">
                        <span class="text-muted line-through" x-text="current.listPrice"></span>
                        <span class="rounded-button bg-accent-soft px-1.5 py-0.5 text-sm font-semibold text-accent" x-text="'-%' + current.discount"></span>
                    </span>
                </template>
                <template x-if="current.lowest30">
                    <p class="w-full text-xs text-muted">{{ __('Son 30 günün en düşük fiyatı') }}: <span x-text="current.lowest30"></span></p>
                </template>
            </div>
            <p class="mt-1 text-xs text-muted">{{ $product->pricesIncludeVat ? __('KDV dahil') : __('KDV hariç') }}</p>
            @if ($card->campaign)
                <p class="mt-3 inline-flex items-center gap-2 rounded-button bg-accent-soft px-3 py-1.5 text-sm font-semibold text-accent">
                    {{ $card->campaign['label'] }}
                    @if ($card->campaign['url'])<a href="{{ $card->campaign['url'] }}" class="text-xs font-normal underline">{{ __('Koşullar') }}</a>@endif
                </p>
                <p class="mt-1 text-xs text-muted">{{ __('Kampanya indirimi sepette uygulanır.') }}</p>
            @endif
            @hook('product.after_price', $product)

            @if ($product->shortDescription)
                <p class="mt-5 text-muted">{{ $product->shortDescription }}</p>
            @endif

            {{-- Varyant seçimi --}}
            @foreach ($product->axes as $axis)
                <fieldset class="mt-6">
                    <legend class="text-sm font-semibold">{{ $axis['name'] }}: <span class="font-normal text-muted" x-text="selectedName({{ $axis['id'] }})"></span></legend>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($axis['values'] as $value)
                            <label class="cursor-pointer">
                                <input type="radio" class="peer sr-only" name="axis-{{ $axis['id'] }}" value="{{ $value['id'] }}" aria-label="{{ $value['name'] }}"
                                       x-model.number="selected[{{ $axis['id'] }}]" :disabled="! isAvailable({{ $axis['id'] }}, {{ $value['id'] }})">
                                <span class="flex items-center gap-2 rounded-button border border-border px-3 py-2 text-sm peer-checked:border-foreground peer-checked:ring-1 peer-checked:ring-[var(--color-foreground)] peer-focus-visible:outline-2 peer-disabled:cursor-not-allowed peer-disabled:opacity-40">
                                    @if ($value['swatch'])<span class="size-4 rounded-full border border-border" style="background-color: {{ $value['swatch'] }}"></span>@endif
                                    {{ $value['name'] }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach

            {{-- Stok durumu --}}
            <p class="mt-6 text-sm" aria-live="polite">
                <template x-if="current.inStock && ! current.backorder">
                    <span class="text-success">● <span x-text="current.lowStock ? '{{ __('Son') }} ' + current.lowStock + ' {{ __('adet!') }}' : '{{ __('Stokta') }}'"></span></span>
                </template>
                <template x-if="current.backorder">
                    <span class="text-warning">● {{ __('Ön sipariş') }}<span x-show="current.backorderDate" x-text="' — {{ __('tahmini') }} ' + current.backorderDate"></span></span>
                </template>
                <template x-if="! current.inStock">
                    <span class="text-danger">● {{ __('Tükendi') }}</span>
                </template>
            </p>

            <form method="post" action="{{ route('store.cart.add') }}" class="mt-4 flex gap-3">
                @csrf
                <input type="hidden" name="variant_id" :value="current.id" value="{{ $product->defaultVariantId }}">
                <label for="quantity" class="sr-only">{{ __('Adet') }}</label>
                <select id="quantity" name="quantity" class="rounded-button border border-border bg-background px-3">
                    @for ($i = 1; $i <= 10; $i++)<option value="{{ $i }}">{{ $i }}</option>@endfor
                </select>
                <button type="submit" class="btn btn-primary flex-1" :disabled="! current.inStock || ! current.id">
                    <span x-text="current.backorder ? '{{ __('Ön sipariş ver') }}' : '{{ __('Sepete ekle') }}'">{{ __('Sepete ekle') }}</span>
                </button>
            </form>
            @hook('product.after_add_to_cart', $product)
            {{-- Stok gelince haber ver: seçili varyant tükendiyse --}}
            <div x-show="! current.inStock && current.id" x-cloak class="mt-4 rounded-card border border-border p-4 text-sm">
                @if (session('stock_alert_ok'))
                    <p role="status" class="text-success">{{ session('stock_alert_ok') }}</p>
                @else
                    <p class="font-medium">{{ __('Stoğa girince haber verelim') }}</p>
                    <form method="post" action="{{ route('store.stock-alert.subscribe') }}" class="mt-2 flex gap-2">
                        @csrf
                        <input type="hidden" name="variant_id" :value="current.id">
                        <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
                        <label for="stock-alert-email" class="sr-only">{{ __('E-posta') }}</label>
                        <input id="stock-alert-email" type="email" name="email" required maxlength="190" value="{{ auth('customer')->user()?->email }}"
                               placeholder="{{ __('E-posta adresiniz') }}" class="min-w-0 flex-1 rounded-button border border-border bg-background px-3 py-2">
                        <button class="btn btn-outline">{{ __('Haber ver') }}</button>
                    </form>
                    @include('theme::partials.turnstile', ['class' => 'mt-2'])
                    @error('email')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                @endif
            </div>
            @auth('customer')
                <form method="post" action="{{ route('store.wishlist.toggle', $product->productId) }}" class="mt-3">
                    @csrf
                    <button class="flex items-center gap-2 text-sm hover:underline" aria-pressed="{{ ($inWishlist ?? false) ? 'true' : 'false' }}">
                        <svg class="size-5 {{ ($inWishlist ?? false) ? 'fill-current text-danger' : '' }}" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" /></svg>
                        {{ ($inWishlist ?? false) ? __('Favorilerde') : __('Favorilere ekle') }}
                    </button>
                </form>
            @else
                <a href="{{ route('login') }}" class="mt-3 flex items-center gap-2 text-sm text-muted hover:underline">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" /></svg>
                    {{ __('Favorilere eklemek için giriş yapın') }}
                </a>
            @endauth
            @if (session('account_status'))<p role="status" class="mt-2 text-xs text-success">{{ session('account_status') }}</p>@endif
            <p class="mt-4 text-xs text-muted">{{ __('Stok kodu') }}: <span x-text="current.sku"></span></p>

            @if (($upSell ?? []) !== [])
                <div class="mt-6 rounded-card border border-border p-4">
                    <h2 class="text-sm font-semibold">{{ __('Bir üst model') }}</h2>
                    <ul class="mt-3 space-y-3">
                        @foreach ($upSell as $card)
                            <li>
                                <a href="{{ $card->url }}" class="flex items-center gap-3 hover:underline">
                                    @if ($card->image)
                                        <img src="{{ $card->image->thumb }}" alt="" width="56" height="56" loading="lazy" class="size-14 rounded-card object-cover">
                                    @endif
                                    <span class="flex-1 text-sm">{{ $card->name }}</span>
                                    <span class="text-sm font-semibold">{{ $card->price }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($product->specs !== [])
                <div class="mt-8 border-t border-border pt-6">
                    <h2 class="text-sm font-semibold">{{ __('Özellikler') }}</h2>
                    <dl class="mt-3 divide-y divide-border text-sm">
                        @foreach ($product->specs as $spec)
                            <div class="grid grid-cols-2 gap-4 py-2"><dt class="text-muted">{{ $spec['name'] }}</dt><dd>{{ $spec['value'] }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            @endif
            @hook('product.after_summary', $product)
        </div>
    </div>

    @if ($product->descriptionHtml)
        <section class="mt-14 max-w-3xl">
            <h2 class="font-heading text-2xl font-semibold">{{ __('Ürün açıklaması') }}</h2>
            {{-- Kaydederken HtmlSanitizer'dan geçti --}}
            <div class="prose-store mt-4">{!! $product->descriptionHtml !!}</div>
        </section>
    @endif

    @region('product_below')

    <section id="yorumlar" class="mt-14 max-w-3xl">
        <h2 class="font-heading text-2xl font-semibold">{{ __('Yorumlar') }}</h2>
        @forelse ($product->reviews as $review)
            <article class="border-b border-border py-5">
                <p class="text-accent" aria-label="{{ __(':n / 5 yıldız', ['n' => $review['rating']]) }}">{{ str_repeat('★', $review['rating']) }}<span class="text-border">{{ str_repeat('★', 5 - $review['rating']) }}</span></p>
                @if ($review['title'])<p class="mt-1 font-semibold">{{ $review['title'] }}</p>@endif
                <p class="mt-1 whitespace-pre-line">{{ $review['body'] }}</p>
                <p class="mt-2 text-xs text-muted">{{ $review['author'] }} · {{ $review['date'] }} @if ($review['verified'])· {{ __('Doğrulanmış alıcı') }}@endif</p>
                @if ($review['reply'])
                    <div class="mt-3 rounded-card bg-surface p-3 text-sm"><span class="font-semibold">{{ store()->name() }}:</span> {{ $review['reply'] }}</div>
                @endif
            </article>
        @empty
            <p class="mt-3 text-muted">{{ __('Henüz yorum yok.') }}</p>
        @endforelse
    </section>

    @if ($related !== [])
        <section class="mt-16">
            <h2 class="font-heading text-2xl font-semibold">{{ __('Bunlar da ilginizi çekebilir') }}</h2>
            <x-theme::product-grid :products="$related" class="mt-6" />
        </section>
    @endif
</div>

<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    function variantPicker(variants, axes, defaultId) {
        const start = variants.find(v => v.id === defaultId) ?? variants[0] ?? {};
        return {
            variants,
            selected: Object.fromEntries(Object.entries(start.options ?? {}).map(([k, v]) => [k, Number(v)])),
            get current() {
                if (axes.length === 0) return start;
                return this.variants.find(v => axes.every(a => Number(v.options[a.id]) === Number(this.selected[a.id]))) ?? { ...start, inStock: false, price: start.price, sku: '—' };
            },
            isAvailable(axisId, valueId) {
                return this.variants.some(v => Number(v.options[axisId]) === valueId
                    && axes.every(a => a.id === axisId || Number(v.options[a.id]) === Number(this.selected[a.id])));
            },
            selectedName(axisId) {
                const axis = axes.find(a => a.id === axisId);
                return axis?.values.find(v => v.id === Number(this.selected[axisId]))?.name ?? '';
            },
        };
    }
</script>
@endsection
