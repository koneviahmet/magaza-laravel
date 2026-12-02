@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'orders'])
    <h1 class="font-heading text-3xl font-semibold">{{ __('Siparişlerim') }}</h1>
    @if ($orders->isEmpty())
        <p class="mt-6 text-muted">{{ __('Henüz siparişiniz yok.') }} <a href="{{ route('store.home') }}" class="underline">{{ __('Alışverişe başlayın') }}</a></p>
    @else
        @include('theme::account._order-list', ['orders' => $orders])
        <div class="mt-6">{{ $orders->links('theme::partials.pagination') }}</div>
    @endif
@include('theme::account._end')
@endsection
