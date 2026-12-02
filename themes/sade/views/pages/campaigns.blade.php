@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-5xl px-4 py-12 sm:px-6">
    <h1 class="font-heading text-4xl font-semibold tracking-tight">{{ __('Kampanyalar') }}</h1>

    @if ($campaigns === [])
        <p class="mt-8 text-muted">{{ __('Şu anda devam eden bir kampanya yok.') }}</p>
    @else
        <ul class="mt-8 grid gap-6 sm:grid-cols-2">
            @foreach ($campaigns as $c)
                <li class="flex flex-col rounded-card border border-border p-6">
                    <h2 class="font-heading text-xl font-semibold"><a href="{{ $c['url'] }}" class="hover:underline">{{ $c['label'] }}</a></h2>
                    @if ($c['description'])<p class="mt-2 text-sm text-muted">{{ \Illuminate\Support\Str::limit($c['description'], 180) }}</p>@endif
                    @if ($c['ends_at'])<p class="mt-3 text-xs text-muted">{{ __('Son gün') }}: {{ $c['ends_at'] }}</p>@endif
                    <a href="{{ $c['url'] }}" class="mt-auto pt-4 text-sm font-medium underline">{{ __('Koşullar ve ürünler') }}</a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
