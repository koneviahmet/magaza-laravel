@extends('theme::layouts.app')

@section('content')
{{-- Açılış sayfası şablonu: başlıksız, tam genişlik; içerik + "home" dışı bloklar için ürün altı bölgesi --}}
<div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
    <div class="prose-store max-w-none">{{ shortcodes((string) $page->getTranslation('body', app()->getLocale())) }}</div>
</div>
@region('product_below')
@endsection
