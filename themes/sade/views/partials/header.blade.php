@php
    // Panelde "Üst menü" tanımlıysa o; değilse kategori ağacı.
    $menu = theme_menu('header') ?: \App\Domain\Catalog\Queries\CategoryTree::menu();
    $centered = theme_setting('layout.header_style') === 'centered';
    $logo = app(\App\Settings\GeneralSettings::class)->logo_path;
@endphp
<header x-data="{ menu: false, search: false }" class="border-b border-border bg-background/95 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 sm:px-6">
        <button type="button" class="-ml-2 p-2 lg:hidden" @click="menu = true" aria-label="{{ __('Menüyü aç') }}">
            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" /></svg>
        </button>

        <a href="{{ route('store.home') }}" @class(['flex items-center gap-2', 'lg:absolute lg:left-1/2 lg:-translate-x-1/2' => $centered])>
            @if ($logo)
                <img src="{{ asset('storage/'.$logo) }}" alt="{{ store()->name() }}" class="h-9 w-auto">
            @else
                <span class="font-heading text-xl font-semibold tracking-tight">{{ store()->name() }}</span>
            @endif
        </a>

        <nav @class(['hidden lg:flex lg:items-center lg:gap-1', 'lg:ml-8' => ! $centered]) aria-label="{{ __('Ana menü') }}">
            @foreach ($menu as $item)
                <div class="group relative">
                    <a href="{{ $item['url'] }}" class="block rounded-button px-3 py-2 text-sm font-medium hover:bg-surface">{{ $item['name'] }}</a>
                    @if ($item['children'] !== [])
                        <div class="invisible absolute left-0 top-full z-50 min-w-64 rounded-card border border-border bg-background p-2 opacity-0 shadow-lg transition group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                            @foreach ($item['children'] as $child)
                                <a href="{{ $child['url'] }}" class="block rounded-button px-3 py-2 text-sm hover:bg-surface">{{ $child['name'] }}</a>
                                @foreach ($child['children'] as $grand)
                                    <a href="{{ $grand['url'] }}" class="block rounded-button py-1.5 pl-6 pr-3 text-sm text-muted hover:bg-surface hover:text-foreground">{{ $grand['name'] }}</a>
                                @endforeach
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </nav>

        <div class="ml-auto flex items-center gap-1">
            <form action="{{ route('store.search') }}" method="get" role="search" class="hidden md:block">
                <label for="q-desktop" class="sr-only">{{ __('Ürün ara') }}</label>
                <input id="q-desktop" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Ürün ara…') }}"
                    class="w-56 rounded-button border border-border bg-surface px-3 py-2 text-sm placeholder:text-muted focus:border-foreground focus:outline-none">
            </form>
            <button type="button" class="p-2 md:hidden" @click="search = !search" aria-label="{{ __('Ara') }}">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
            </button>
            <a href="{{ auth('customer')->check() ? route('store.account.dashboard') : route('login') }}" class="p-2" aria-label="{{ auth('customer')->check() ? __('Hesabım') : __('Giriş yap') }}">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" /></svg>
            </a>
            @php($cartCount = (int) app(\App\Domain\Cart\CartResolver::class)->current()?->items()->sum('quantity'))
            <a href="{{ route('store.cart') }}" class="relative p-2" aria-label="{{ __('Sepet') }}{{ $cartCount ? ' ('.$cartCount.')' : '' }}">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                @if ($cartCount)<span class="absolute right-0 top-0 flex size-5 items-center justify-center rounded-full bg-primary text-[11px] font-semibold text-on-primary" aria-hidden="true">{{ $cartCount }}</span>@endif
            </a>
        </div>
    </div>

    <form x-show="search" x-cloak action="{{ route('store.search') }}" method="get" role="search" class="border-t border-border px-4 py-3 md:hidden">
        <label for="q-mobile" class="sr-only">{{ __('Ürün ara') }}</label>
        <input id="q-mobile" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Ürün ara…') }}" class="w-full rounded-button border border-border bg-surface px-3 py-2">
    </form>

    {{-- Mobil menü --}}
    <div x-show="menu" x-cloak class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="{{ __('Menü') }}" @keydown.escape.window="menu = false">
        <div class="absolute inset-0 bg-black/40" @click="menu = false"></div>
        <nav class="absolute inset-y-0 left-0 w-80 max-w-[85vw] overflow-y-auto bg-background p-4 shadow-xl">
            <div class="mb-4 flex items-center justify-between">
                <span class="font-heading text-lg font-semibold">{{ store()->name() }}</span>
                <button type="button" class="p-2" @click="menu = false" aria-label="{{ __('Menüyü kapat') }}">
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            @foreach ($menu as $item)
                <a href="{{ $item['url'] }}" class="block border-b border-border py-3 font-medium">{{ $item['name'] }}</a>
                @foreach ($item['children'] as $child)
                    <a href="{{ $child['url'] }}" class="block py-2 pl-4 text-muted">{{ $child['name'] }}</a>
                @endforeach
            @endforeach
        </nav>
    </div>
</header>
