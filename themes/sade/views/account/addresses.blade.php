@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'addresses'])
    <div class="flex items-center justify-between gap-4">
        <h1 class="font-heading text-3xl font-semibold">{{ __('Adreslerim') }}</h1>
        <a href="{{ route('store.account.addresses.create') }}" class="btn btn-primary">{{ __('Yeni adres') }}</a>
    </div>
    @if ($addresses->isEmpty())
        <p class="mt-6 text-muted">{{ __('Kayıtlı adresiniz yok. Adres kaydederseniz ödeme adımında otomatik dolar.') }}</p>
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2">
            @foreach ($addresses as $address)
                <div class="rounded-card border border-border p-5 text-sm">
                    <p class="font-medium">{{ $address->label ?: __('Adres') }} @if ($address->is_default)<span class="ml-1 rounded-button bg-primary-soft px-2 py-0.5 text-xs">{{ __('Varsayılan') }}</span>@endif</p>
                    <p class="mt-2">{{ $address->first_name }} {{ $address->last_name }} · {{ $address->phone }}</p>
                    <p class="text-muted">{{ $address->oneLine() }}</p>
                    @if ($address->billing_type === 'corporate')<p class="text-muted">{{ $address->company_name }} — {{ $address->tax_office }} / {{ $address->tax_number }}</p>@endif
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('store.account.addresses.edit', $address->id) }}" class="underline">{{ __('Düzenle') }}</a>
                        @unless ($address->is_default)
                            <form method="post" action="{{ route('store.account.addresses.default', $address->id) }}">@csrf<button class="underline">{{ __('Varsayılan yap') }}</button></form>
                        @endunless
                        <form method="post" action="{{ route('store.account.addresses.destroy', $address->id) }}" x-data @submit="if (!confirm(@js(__('Adres silinsin mi?')))) $event.preventDefault()">
                            @csrf @method('DELETE')<button class="text-danger underline">{{ __('Sil') }}</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@include('theme::account._end')
@endsection
