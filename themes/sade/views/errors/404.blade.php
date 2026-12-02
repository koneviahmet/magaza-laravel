@extends('theme::layouts.app', ['seo' => new \App\View\Data\Seo(title: '404 — '.store()->name(), noindex: true)])

@section('content')
<div class="mx-auto max-w-xl px-4 py-24 text-center">
    <p class="font-heading text-6xl font-semibold text-accent">404</p>
    <h1 class="mt-4 text-2xl font-semibold">{{ __('Aradığınız sayfa bulunamadı') }}</h1>
    <p class="mt-2 text-muted">{{ __('Sayfa taşınmış ya da kaldırılmış olabilir.') }}</p>
    <div class="mt-8 flex justify-center gap-3">
        <a href="{{ route('store.home') }}" class="btn btn-primary">{{ __('Ana sayfaya dön') }}</a>
        <a href="{{ route('store.search') }}" class="btn btn-outline">{{ __('Ürünlere göz at') }}</a>
    </div>
</div>
@endsection
