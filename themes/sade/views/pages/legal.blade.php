@extends('theme::layouts.app')

@section('content')
<article class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
    <h1 class="font-heading text-4xl font-semibold tracking-tight">{{ $doc->title }}</h1>
    <p class="mt-2 text-sm text-muted">{{ __('Sürüm :v · Yürürlük: :date', ['v' => $doc->version, 'date' => $doc->published_at?->timezone(config('app.timezone'))->format('d.m.Y')]) }}</p>
    {{-- Metin yayınlanırken HtmlSanitizer ile temizlendi; yer tutucular bu sayfada doldurulmaz. --}}
    <div class="prose-store mt-8">{!! $doc->body_template !!}</div>
</article>
@endsection
