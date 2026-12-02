@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'dashboard'])
    <h1 class="font-heading text-3xl font-semibold">{{ __('Merhaba, :name', ['name' => $customer->first_name]) }}</h1>

    @if ($customer->status === \App\Domain\Customer\Enums\CustomerStatus::PendingDeletion)
        <div role="alert" class="mt-6 rounded-card border border-warning bg-surface p-4 text-sm">
            <p>{{ __('Hesabınız silinmek üzere. Vazgeçtiyseniz talebi iptal edebilirsiniz.') }}</p>
            <form method="post" action="{{ route('store.account.privacy.cancel') }}" class="mt-3">@csrf<button class="btn btn-outline">{{ __('Silme talebini iptal et') }}</button></form>
        </div>
    @endif

    @unless ($customer->hasVerifiedEmail())
        <div class="mt-6 rounded-card border border-border bg-surface p-4 text-sm">
            {{ __(':email adresine gönderdiğimiz bağlantıyla e-postanızı doğrulayın. Doğrulamadan sonra önceki siparişleriniz de hesabınızda görünür.', ['email' => $customer->email]) }}
            <a href="{{ route('verification.notice') }}" class="ml-1 underline">{{ __('Bağlantıyı tekrar gönder') }}</a>
        </div>
    @endunless

    <div class="mt-8 grid gap-4 sm:grid-cols-3">
        <a href="{{ route('store.account.orders') }}" class="rounded-card border border-border p-5 hover:bg-surface"><p class="text-sm text-muted">{{ __('Siparişlerim') }}</p><p class="mt-1 text-2xl font-semibold">{{ $customer->hasVerifiedEmail() ? $customer->orders()->count() : '—' }}</p></a>
        <a href="{{ route('store.account.addresses') }}" class="rounded-card border border-border p-5 hover:bg-surface"><p class="text-sm text-muted">{{ __('Kayıtlı adres') }}</p><p class="mt-1 text-2xl font-semibold">{{ $addressCount }}</p></a>
        <a href="{{ route('store.account.wishlist') }}" class="rounded-card border border-border p-5 hover:bg-surface"><p class="text-sm text-muted">{{ __('Favori') }}</p><p class="mt-1 text-2xl font-semibold">{{ $wishlistCount }}</p></a>
    </div>

    @if ($recentOrders->isNotEmpty())
        <h2 class="mt-10 font-semibold">{{ __('Son siparişler') }}</h2>
        @include('theme::account._order-list', ['orders' => $recentOrders])
    @endif
@include('theme::account._end')
@endsection
