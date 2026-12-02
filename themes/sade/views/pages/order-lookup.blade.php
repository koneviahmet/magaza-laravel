@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-md px-4 py-16 sm:px-6">
    <h1 class="font-heading text-3xl font-semibold">{{ __('Sipariş takibi') }}</h1>
    <p class="mt-2 text-sm text-muted">{{ __('Sipariş numaranızı ve siparişte kullandığınız e-posta adresini girin.') }}</p>

    <form method="post" action="{{ route('store.order.lookup.submit') }}" class="mt-8 space-y-4">
        @csrf
        <label class="block text-sm">
            <span class="font-medium">{{ __('Sipariş numarası') }}</span>
            <input name="number" value="{{ old('number') }}" required maxlength="32" placeholder="TSB-2026-000001" autocomplete="off"
                   class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2 uppercase">
        </label>
        <label class="block text-sm">
            <span class="font-medium">{{ __('E-posta') }}</span>
            <input type="email" name="email" required maxlength="190" autocomplete="email"
                   class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
        </label>
        @if ($errors->any())<p role="alert" class="text-sm text-danger">{{ $errors->first() }}</p>@endif
@include('theme::partials.turnstile')
        <button class="btn btn-primary w-full">{{ __('Siparişimi göster') }}</button>
    </form>
</div>
@endsection
