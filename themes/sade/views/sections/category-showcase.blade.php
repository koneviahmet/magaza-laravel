{{-- Bölüm: kategori vitrini — ayarlar: title, limit --}}
@php
    $categories = \App\Domain\Catalog\Models\Category::query()->with('media')->where('is_active', true)->whereNotNull('parent_id')
        ->whereHas('products', fn ($q) => $q->visible())->withCount(['products' => fn ($q) => $q->visible()])
        ->orderBy('_lft')->limit((int) ($settings['limit'] ?? 6))->get();
@endphp
@if ($categories->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-14 sm:px-6">
        <h2 class="font-heading text-2xl font-semibold">{{ $settings['title'] ?? __('Kategoriler') }}</h2>
        <div class="mt-6 grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
            @foreach ($categories as $category)
                <a href="{{ route('store.category', $category->slug) }}" class="group block">
                    <div class="aspect-square overflow-hidden rounded-card bg-surface">
                        @if ($image = $category->getFirstMediaUrl('image'))
                            <img src="{{ $image }}" alt="" loading="lazy" class="size-full object-cover transition group-hover:scale-105">
                        @else
                            <x-theme::placeholder-image class="size-full" />
                        @endif
                    </div>
                    <p class="mt-2 text-sm font-medium group-hover:underline">{{ $category->getTranslation('name', app()->getLocale()) }}</p>
                    <p class="text-xs text-muted">{{ trans_choice(':count ürün|:count ürün', $category->products_count, ['count' => $category->products_count]) }}</p>
                </a>
            @endforeach
        </div>
    </section>
@endif
