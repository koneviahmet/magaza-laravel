@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6" x-data="{ filters: false }">
    @include('theme::partials.breadcrumb', ['items' => $breadcrumb])

    <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="font-heading text-3xl font-semibold tracking-tight">{{ $title }}</h1>
            <p class="mt-1 text-sm text-muted">{{ trans_choice(':count ürün|:count ürün', $products->total(), ['count' => $products->total()]) }}</p>
        </div>
        <form method="get" class="flex items-center gap-2">
            @if (isset($term) && $term !== '')<input type="hidden" name="q" value="{{ $term }}">@endif
            @foreach ($activeFilters as $code => $values)
                @foreach ($values as $value)<input type="hidden" name="f[{{ $code }}][]" value="{{ $value }}">@endforeach
            @endforeach
            <label for="sirala" class="text-sm text-muted">{{ __('Sırala') }}</label>
            <select id="sirala" name="sirala" x-data @change="$el.form.submit()" class="rounded-button border border-border bg-background px-3 py-2 text-sm">
                @foreach ($sorts as $key => $label)
                    <option value="{{ $key }}" @selected($sort === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
            <button type="button" class="btn btn-outline py-2 lg:hidden" @click="filters = !filters" :aria-expanded="filters">{{ __('Filtrele') }}</button>
        </form>
    </div>

    @if ($description)
        <div class="prose-store mt-4 max-w-3xl text-muted">{!! $description !!}</div>
    @endif

    @if ($children->isNotEmpty())
        <div class="mt-6 flex flex-wrap gap-2">
            @foreach ($children as $child)
                <a href="{{ route('store.category', $child->slug) }}" class="rounded-button border border-border px-3 py-1.5 text-sm hover:border-foreground">{{ $child->getTranslation('name', app()->getLocale()) }}</a>
            @endforeach
        </div>
    @endif

    <div class="mt-8 grid gap-8 lg:grid-cols-[16rem_1fr]">
        {{-- Filtreler --}}
        <aside :class="filters ? 'block' : 'hidden lg:block'" aria-label="{{ __('Filtreler') }}">
            <form method="get" class="space-y-6">
                @if (isset($term) && $term !== '')<input type="hidden" name="q" value="{{ $term }}">@endif
                <input type="hidden" name="sirala" value="{{ $sort }}">

                <fieldset>
                    <legend class="text-sm font-semibold">{{ __('Fiyat (₺)') }}</legend>
                    <div class="mt-2 flex items-center gap-2">
                        <label class="sr-only" for="min">{{ __('En az') }}</label>
                        <input id="min" name="min" inputmode="decimal" value="{{ $priceMin }}" placeholder="{{ __('En az') }}" class="w-full rounded-button border border-border bg-background px-2 py-1.5 text-sm">
                        <span class="text-muted">–</span>
                        <label class="sr-only" for="max">{{ __('En çok') }}</label>
                        <input id="max" name="max" inputmode="decimal" value="{{ $priceMax }}" placeholder="{{ __('En çok') }}" class="w-full rounded-button border border-border bg-background px-2 py-1.5 text-sm">
                    </div>
                </fieldset>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="stokta" value="1" @checked(request()->boolean('stokta')) class="size-4 accent-[var(--color-primary)]">
                    {{ __('Yalnızca stoktakiler') }}
                </label>

                @foreach ($facets as $attribute)
                    @if ($attribute->values->isNotEmpty())
                        <fieldset>
                            <legend class="text-sm font-semibold">{{ $attribute->getTranslation('name', app()->getLocale()) }}</legend>
                            <div class="mt-2 space-y-1.5">
                                @foreach ($attribute->values as $value)
                                    <label class="flex items-center gap-2 text-sm">
                                        <input type="checkbox" name="f[{{ $attribute->code }}][]" value="{{ $value->slug }}"
                                            @checked(in_array($value->slug, $activeFilters[$attribute->code] ?? [], true)) class="size-4 accent-[var(--color-primary)]">
                                        @if ($value->swatch)<span class="size-3.5 rounded-full border border-border" style="background-color: {{ $value->swatch }}"></span>@endif
                                        {{ $value->getTranslation('value', app()->getLocale()) }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                @endforeach

                <div class="flex gap-2">
                    <button type="submit" class="btn btn-primary flex-1 py-2">{{ __('Uygula') }}</button>
                    <a href="{{ url()->current() }}{{ isset($term) && $term !== '' ? '?q='.urlencode($term) : '' }}" class="btn btn-outline py-2">{{ __('Temizle') }}</a>
                </div>
            </form>
            @region('shop_sidebar')
        </aside>

        <div>
            @if ($products->isEmpty())
                <div class="rounded-card border border-dashed border-border p-12 text-center">
                    <p class="font-medium">{{ __('Bu kriterlere uygun ürün bulunamadı.') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('Filtreleri azaltmayı veya farklı bir arama yapmayı deneyin.') }}</p>
                </div>
            @else
                @hook('category.before_grid', $title)
                <x-theme::product-grid :products="$products" />
                @hook('category.after_grid', $title)
                {{ $products->links() }}
            @endif
        </div>
    </div>
</div>
@endsection
