{{-- Hesabım sayfalarının ortak iskeleti: sol menü + içerik. Kullanım: @include('theme::account._layout', ['active' => 'orders']) ... @include('theme::account._end') --}}
@php
    $nav = [
        'dashboard' => [__('Özet'), route('store.account.dashboard')],
        'orders' => [__('Siparişlerim'), route('store.account.orders')],
        'addresses' => [__('Adreslerim'), route('store.account.addresses')],
        'wishlist' => [__('Favorilerim'), route('store.account.wishlist')],
        'profile' => [__('Bilgilerim'), route('store.account.profile')],
        'security' => [__('Güvenlik'), route('store.account.security')],
        'privacy' => [__('Gizlilik ve verilerim'), route('store.account.privacy')],
    ];
@endphp
<div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-[220px_1fr]">
    <nav aria-label="{{ __('Hesap menüsü') }}" class="text-sm">
        <p class="mb-3 font-heading text-lg font-semibold">{{ __('Hesabım') }}</p>
        <ul class="flex gap-1 overflow-x-auto md:flex-col">
            @foreach ($nav as $key => [$label, $url])
                <li><a href="{{ $url }}" @class(['block whitespace-nowrap rounded-button px-3 py-2', 'bg-surface font-medium' => ($active ?? '') === $key, 'text-muted hover:text-foreground' => ($active ?? '') !== $key])
                       @if (($active ?? '') === $key) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
            @hook('account.menu')
            <li>
                <form method="post" action="{{ route('logout') }}">@csrf
                    <button class="block w-full whitespace-nowrap rounded-button px-3 py-2 text-left text-muted hover:text-foreground">{{ __('Çıkış yap') }}</button>
                </form>
            </li>
        </ul>
    </nav>
    <div>
        @foreach (['account_status' => 'border-success text-success', 'account_error' => 'border-danger text-danger'] as $key => $classes)
            @if (session($key))
                <div role="{{ $key === 'account_error' ? 'alert' : 'status' }}" class="mb-6 rounded-card border bg-surface px-4 py-3 text-sm {{ $classes }}">{{ session($key) }}</div>
            @endif
        @endforeach
