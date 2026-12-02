@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
    <nav class="text-sm text-muted" aria-label="{{ __('Sayfa yolu') }}"><a href="{{ route('store.campaigns') }}" class="hover:underline">{{ __('Kampanyalar') }}</a></nav>
    <h1 class="mt-2 font-heading text-4xl font-semibold tracking-tight">{{ $campaign['label'] }}</h1>

    <section class="mt-6 max-w-3xl rounded-card bg-surface p-6 text-sm" aria-labelledby="kosullar">
        <h2 id="kosullar" class="font-semibold">{{ __('Kampanya koşulları') }}</h2>
        @if ($campaign['description'])<p class="mt-2 whitespace-pre-line">{{ $campaign['description'] }}</p>@endif
        <ul class="mt-3 list-disc space-y-1 pl-5 text-muted">
            @if ($campaign['starts_at'])<li>{{ __('Başlangıç') }}: {{ $campaign['starts_at'] }}</li>@endif
            <li>{{ __('Bitiş') }}: {{ $campaign['ends_at'] ?? __('Stoklarla / duyuruya kadar') }}</li>
            @foreach ($campaign['conditions'] as $condition)<li>{{ $condition }}</li>@endforeach
            @foreach ($scope['categories'] as $cat)<li>{{ __('Kategori') }}: <a href="{{ $cat['url'] }}" class="underline">{{ $cat['name'] }}</a></li>@endforeach
            @foreach ($scope['brands'] as $brand)<li>{{ __('Marka') }}: <a href="{{ $brand['url'] }}" class="underline">{{ $brand['name'] }}</a></li>@endforeach
            <li>{{ __('İndirim sepette otomatik hesaplanır; ürün sayfalarındaki fiyatlar indirim öncesidir.') }}</li>
        </ul>
    </section>

    @if ($products->isNotEmpty())
        <h2 class="mt-12 font-heading text-2xl font-semibold">{{ __('Kampanyalı ürünler') }}</h2>
        <x-theme::product-grid :products="$products" class="mt-6" />
        <div class="mt-8">{{ $products->links() }}</div>
    @endif
</div>
@endsection
