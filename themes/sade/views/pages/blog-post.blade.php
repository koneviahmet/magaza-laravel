@extends('theme::layouts.app')

@section('content')
<article class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
    @include('theme::partials.breadcrumb', ['items' => array_values(array_filter([
        ['name' => __('Blog'), 'url' => route('store.blog.index')],
        $post->category ? ['name' => $post->category->getTranslation('name', app()->getLocale()), 'url' => $post->category->url()] : null,
        ['name' => $title, 'url' => null],
    ]))])
    <h1 class="mt-4 font-heading text-4xl font-semibold tracking-tight">{{ $title }}</h1>
    <p class="mt-3 text-sm text-muted">{{ $post->published_at?->translatedFormat('d F Y') }} · {{ __(':n dk okuma', ['n' => $post->reading_minutes]) }}</p>
    @if ($cover = $post->getFirstMediaUrl('cover'))
        <img src="{{ $cover }}" alt="" class="mt-8 w-full rounded-card object-cover">
    @endif
    {{-- Gövde kaydedilirken HtmlSanitizer ile temizlendi. --}}
    <div class="prose-store mt-8">{{ shortcodes((string) $post->getTranslation('body', app()->getLocale())) }}</div>

    @if ($post->tags->isNotEmpty())
        <ul class="mt-10 flex flex-wrap gap-2 text-sm" aria-label="{{ __('Etiketler') }}">
            @foreach ($post->tags as $tag)
                <li><a href="{{ $tag->url() }}" class="rounded-button border border-border px-3 py-1 text-muted hover:text-foreground">#{{ $tag->name }}</a></li>
            @endforeach
        </ul>
    @endif

    @if ($related->isNotEmpty())
        <aside class="mt-16 border-t border-border pt-8">
            <h2 class="font-semibold">{{ __('Benzer yazılar') }}</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @foreach ($related as $r)<li><a href="{{ $r->url() }}" class="underline">{{ $r->getTranslation('title', app()->getLocale()) }}</a></li>@endforeach
            </ul>
        </aside>
    @endif
</article>
@endsection
