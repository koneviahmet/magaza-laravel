@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-12 sm:px-6">
    <h1 class="font-heading text-4xl font-semibold tracking-tight">{{ $title }}</h1>

    @if ($categories->isNotEmpty())
        <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('Blog kategorileri') }}">
            <a href="{{ route('store.blog.index') }}" @class(['rounded-button border px-3 py-1.5', 'border-foreground font-medium' => ! $active, 'border-border text-muted hover:text-foreground' => $active])>{{ __('Tümü') }}</a>
            @foreach ($categories as $category)
                <a href="{{ $category->url() }}" @class(['rounded-button border px-3 py-1.5', 'border-foreground font-medium' => $active?->is($category), 'border-border text-muted hover:text-foreground' => ! $active?->is($category)])>{{ $category->getTranslation('name', app()->getLocale()) }}</a>
            @endforeach
        </nav>
    @endif

    @if ($posts->isEmpty())
        <p class="mt-10 text-muted">{{ __('Henüz yazı yok.') }}</p>
    @else
        <div class="mt-10 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($posts as $post)
                <article class="group">
                    <a href="{{ $post->url() }}" class="block overflow-hidden rounded-card bg-surface">
                        @if ($cover = $post->getFirstMediaUrl('cover', 'card'))
                            <img src="{{ $cover }}" alt="" loading="lazy" class="aspect-video w-full object-cover transition group-hover:scale-105">
                        @else
                            <div class="aspect-video w-full bg-primary-soft"></div>
                        @endif
                    </a>
                    <p class="mt-4 text-xs uppercase tracking-wide text-muted">{{ $post->category?->getTranslation('name', app()->getLocale()) }} · {{ $post->published_at?->translatedFormat('d F Y') }}</p>
                    <h2 class="mt-1 font-heading text-xl font-semibold"><a href="{{ $post->url() }}" class="hover:underline">{{ $post->getTranslation('title', app()->getLocale()) }}</a></h2>
                    @if ($excerpt = $post->getTranslation('excerpt', app()->getLocale()))<p class="mt-2 text-sm text-muted">{{ $excerpt }}</p>@endif
                </article>
            @endforeach
        </div>
        <div class="mt-10">{{ $posts->links('theme::partials.pagination') }}</div>
    @endif
</div>
@endsection
