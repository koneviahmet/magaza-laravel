{{-- Giriş/kayıt ekranları için ortak kart. $title, $subtitle; içerik $slot yerine @include ile gelen bölüm. --}}
<div class="mx-auto max-w-md px-4 py-14 sm:px-6">
    <h1 class="font-heading text-3xl font-semibold tracking-tight">{{ $title }}</h1>
    @isset($subtitle)<p class="mt-2 text-sm text-muted">{{ $subtitle }}</p>@endisset
    @if (session('status'))
        <div role="status" class="mt-6 rounded-card border border-success bg-surface px-4 py-3 text-sm text-success">{{ __(session('status')) }}</div>
    @endif
