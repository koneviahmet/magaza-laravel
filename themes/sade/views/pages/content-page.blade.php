@extends('theme::layouts.app')

@section('content')
<article class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
    @include('theme::partials.breadcrumb', ['items' => [['name' => $title, 'url' => null]]])
    <h1 class="mt-4 font-heading text-4xl font-semibold tracking-tight">{{ $title }}</h1>
    {{-- Gövde kaydedilirken HtmlSanitizer ile temizlendi. --}}
    <div class="prose-store mt-8">{{ shortcodes((string) $page->getTranslation('body', app()->getLocale())) }}</div>
</article>
@endsection
