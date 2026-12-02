<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · Mağaza kurulumu</title>
    @vite(['resources/css/installer.css', 'resources/js/storefront.js'])
</head>
<body class="min-h-screen bg-stone-50 text-stone-900 antialiased">
    <div class="mx-auto grid max-w-5xl gap-8 px-4 py-10 md:grid-cols-[220px_1fr]">
        <aside>
            <p class="text-lg font-semibold">Mağaza kurulumu</p>
            <p class="text-xs text-stone-500">Çekirdek {{ config('store.core_version') }}</p>
            @if (session('installer.authorized'))
                <ol class="mt-6 space-y-1 text-sm">
                    @foreach ($steps as $slug => $label)
                        @php($done = session("installer.completed.{$slug}") === true)
                        @php($current = request()->route('step') === $slug)
                        <li class="flex items-center gap-2 rounded-md px-2 py-1.5 {{ $current ? 'bg-white font-semibold shadow-sm' : '' }}">
                            <span class="flex size-5 items-center justify-center rounded-full text-[11px] {{ $done ? 'bg-emerald-600 text-white' : 'border border-stone-300 text-stone-500' }}" aria-hidden="true">{{ $done ? '✓' : $loop->iteration }}</span>
                            @if ($done || $current)<a href="{{ route('installer.step', $slug) }}" @if ($current) aria-current="step" @endif>{{ $label }}</a>@else<span class="text-stone-500">{{ $label }}</span>@endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </aside>
        <main>
            <h1 class="text-2xl font-semibold tracking-tight">{{ $title }}</h1>
            @if (session('installer_status'))<p role="status" class="mt-4 rounded-md border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm text-emerald-800">{{ session('installer_status') }}</p>@endif
            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <p class="font-semibold">Devam etmeden önce düzeltin:</p>
                    <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif
            <div class="mt-6">@yield('content')</div>
        </main>
    </div>
</body>
</html>
