{{-- Bölüm: yeni gelenler — ayarlar: title, limit --}}
@php($products = (new \App\Domain\Catalog\Queries\ProductQuery)->sort('yeni')->take((int) ($settings['limit'] ?? 8))->map(fn ($p) => \App\View\Data\ProductCard::fromProduct($p)))
@if ($products->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-14 sm:px-6">
        <div class="flex items-end justify-between gap-4">
            <h2 class="font-heading text-2xl font-semibold">{{ $settings['title'] ?? __('Yeni gelenler') }}</h2>
            <a href="{{ route('store.search', ['sirala' => 'yeni']) }}" class="text-sm font-medium hover:underline">{{ __('Tümünü gör') }} →</a>
        </div>
        <x-theme::product-grid :products="$products" class="mt-6" />
    </section>
@endif
