@extends('installer.layout')

@section('content')
<div class="space-y-6">
    <div class="i-card space-y-3 text-sm">
        <p class="text-base font-semibold text-emerald-700">Mağazanız kuruldu. Kurulum sihirbazı artık kapalı.</p>
        <p>Yönetim paneli: <a href="{{ $adminUrl }}" class="font-mono underline">{{ $adminUrl }}</a> — ilk girişte iki adımlı doğrulamayı kurun.</p>
        <p>Mağaza: <a href="{{ $storeUrl }}" class="underline">{{ $storeUrl }}</a></p>
        <a href="{{ route('installer.config') }}" class="i-btn-outline">Kurulum yapılandırmasını indir (install.json, parolasız)</a>
    </div>
    @if ($checks !== [])
        <div class="i-card text-sm">
            <p class="font-semibold">Yayına almadan önce</p>
            <ul class="mt-3 space-y-2">
                @foreach ($checks as $c)
                    <li class="flex gap-2"><span class="{{ $c['status'] === \App\Support\Install\Doctor::FAIL ? 'text-red-700' : 'text-amber-700' }}">●</span><span><strong>{{ $c['group'] }} · {{ $c['check'] }}</strong> — {{ $c['detail'] }}</span></li>
                @endforeach
            </ul>
            <p class="mt-4 text-stone-600">Sunucuda <code>php artisan store:doctor</code> ile tekrar denetleyin. Yayın adımları: <code>docs/LAUNCH.md</code>.</p>
        </div>
    @endif
</div>
@endsection
