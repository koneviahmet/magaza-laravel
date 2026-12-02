@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'wishlist'])
    <h1 class="font-heading text-3xl font-semibold">{{ __('Favorilerim') }}</h1>
    @if ($cards === [] && $unavailable->isEmpty())
        <p class="mt-6 text-muted">{{ __('Favori listeniz boş. Ürün sayfalarındaki kalp düğmesiyle ekleyebilirsiniz.') }}</p>
    @else
        <x-theme::product-grid :products="$cards" class="mt-6" />
        @if ($unavailable->isNotEmpty())
            <h2 class="mt-10 font-semibold">{{ __('Artık satışta olmayanlar') }}</h2>
            <ul class="mt-3 space-y-2 text-sm text-muted">
                @foreach ($unavailable as $product)
                    <li class="flex items-center justify-between gap-4">{{ $product->getTranslation('name', app()->getLocale()) }}
                        <form method="post" action="{{ route('store.wishlist.toggle', $product->id) }}">@csrf<button class="underline">{{ __('Kaldır') }}</button></form>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
@include('theme::account._end')
@endsection
