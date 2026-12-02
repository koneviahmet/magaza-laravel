@php($sticky = theme_setting('layout.sticky_header', true))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ hook_filter('seo.title', $seo->title) }}</title>
    @if ($seo->description)<meta name="description" content="{{ $seo->description }}">@endif
    <meta name="robots" content="{{ $seo->robots() }}">
    @if ($seo->canonical)<link rel="canonical" href="{{ $seo->canonical }}">@endif
    <meta property="og:title" content="{{ $seo->title }}">
    <meta property="og:type" content="{{ $seo->type }}">
    <meta property="og:url" content="{{ $seo->canonical }}">
    <meta property="og:site_name" content="{{ store()->name() }}">
    @if ($seo->description)<meta property="og:description" content="{{ $seo->description }}">@endif
    @if ($seo->image)<meta property="og:image" content="{{ $seo->image }}">@endif
    @if ($verification = app(\App\Settings\SeoSettings::class)->google_site_verification)<meta name="google-site-verification" content="{{ $verification }}">@endif
    @if ($favicon = app(\App\Settings\GeneralSettings::class)->favicon_path)<link rel="icon" href="{{ asset('storage/'.$favicon) }}">@endif
    @themeAssets
    @themeTokens
    @if (request()->routeIs('store.home'))
        {{-- Organization + WebSite (site içi arama) yapılandırılmış verisi --}}
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" type="application/ld+json">{!! json_encode(\App\Support\StructuredData::homepage(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif
    @include('theme::partials.tracking')
    @if ($seo->jsonLd)
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" type="application/ld+json">{!! json_encode(array_filter($seo->jsonLd, fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif
    @hook('head')
</head>
<body class="{{ implode(' ', array_map('strval', (array) hook_filter('body.classes', ['flex', 'min-h-screen', 'flex-col', 'bg-background', 'text-foreground']))) }}">
    @hook('body.open')
    <a href="#icerik" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-button focus:bg-primary focus:px-4 focus:py-2 focus:text-on-primary">{{ __('İçeriğe geç') }}</a>

    @include('theme::partials.announcement')
    <div @class(['sticky top-0 z-40' => $sticky])>
        @include('theme::partials.header')
    </div>
    @hook('header.after')
    @region('header_top')

    <main id="icerik" class="flex-1">
        @yield('content')
    </main>

    @region('footer_top')
    @hook('footer.before')
    @include('theme::partials.footer')
    @hook('footer.after')
    @include('theme::partials.cookie-banner')
    @vite('resources/js/storefront.js')
    @hook('body.close')
</body>
</html>
