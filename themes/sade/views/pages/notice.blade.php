@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-xl px-4 py-24 text-center">
    <h1 class="font-heading text-3xl font-semibold">{{ $title }}</h1>
    <p class="mt-3 text-muted">{{ $text }}</p>
    <a href="{{ route('store.home') }}" class="btn btn-primary mt-8">{{ __('Alışverişe devam et') }}</a>
</div>
@endsection
