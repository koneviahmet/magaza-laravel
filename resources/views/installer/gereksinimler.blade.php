@extends('installer.layout')

@section('content')
<div class="i-card">
    <ul class="divide-y divide-stone-100 text-sm">
        @foreach ($requirements as $r)
            <li class="flex flex-wrap items-start gap-3 py-3">
                <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] text-white {{ $r['ok'] ? 'bg-emerald-600' : ($r['critical'] ? 'bg-red-600' : 'bg-amber-500') }}" aria-hidden="true">{{ $r['ok'] ? '✓' : '!' }}</span>
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ $r['label'] }} <span class="sr-only">{{ $r['ok'] ? 'tamam' : ($r['critical'] ? 'kritik eksik' : 'uyarı') }}</span></p>
                    <p class="text-xs text-stone-500">{{ $r['detail'] }}</p>
                    @if ($r['fix'])<pre class="mt-2 overflow-x-auto rounded bg-stone-100 px-3 py-2 font-mono text-xs select-all">{{ $r['fix'] }}</pre>@endif
                </div>
            </li>
        @endforeach
    </ul>
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ route('installer.step', 'gereksinimler') }}" class="i-btn-outline">Tekrar denetle</a>
        @if ($passes)
            <form method="post" action="{{ route('installer.save', 'gereksinimler') }}">@csrf<button class="i-btn">Devam</button></form>
        @else
            <p class="self-center text-sm text-red-700">Kırmızı maddeler giderilmeden devam edilemez.</p>
        @endif
    </div>
</div>
@endsection
