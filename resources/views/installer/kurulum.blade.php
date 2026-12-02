@extends('installer.layout')

@section('content')
@php
    $list = collect($runSteps)->map(fn ($s, $k) => ['key' => $k, 'label' => $s['label'], 'status' => ($progress[$k]['status'] ?? null) === 'done' && $k !== 'finish' ? 'done' : 'pending', 'message' => null])->values();
@endphp
<div class="i-card" x-data="installRun(@js($list), @js(route('installer.run', ['key' => '__KEY__'])), @js(csrf_token()), @js(route('installer.done')))">
    <p class="text-sm text-stone-600">Her adım ayrı çalışır; bir adım başarısız olursa sorunu giderip "Tekrar dene" ile kaldığı yerden sürdürebilirsiniz. Sayfayı kapatmayın.</p>
    <ol class="mt-5 space-y-2 text-sm" aria-live="polite">
        <template x-for="step in steps" :key="step.key">
            <li class="flex items-start gap-3 rounded-md border border-stone-100 px-3 py-2">
                <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full text-[11px]"
                      :class="{ 'bg-emerald-600 text-white': step.status === 'done', 'bg-red-600 text-white': step.status === 'failed', 'border border-stone-300 text-stone-400': step.status === 'pending', 'animate-pulse bg-stone-900 text-white': step.status === 'running' }"
                      x-text="step.status === 'done' ? '✓' : (step.status === 'failed' ? '!' : '')" aria-hidden="true"></span>
                <span class="flex-1">
                    <span class="font-medium" x-text="step.label"></span>
                    <span class="sr-only" x-text="{ done: 'tamamlandı', failed: 'başarısız', running: 'çalışıyor', pending: 'bekliyor' }[step.status]"></span>
                    <span class="block text-xs" :class="step.status === 'failed' ? 'text-red-700' : 'text-stone-500'" x-show="step.message" x-text="step.message"></span>
                </span>
            </li>
        </template>
    </ol>
    <div class="mt-6 flex gap-3">
        <button type="button" class="i-btn" @click="start()" :disabled="running" x-text="failed ? 'Tekrar dene' : (running ? 'Kuruluyor…' : 'Kurulumu başlat')">Kurulumu başlat</button>
    </div>
</div>

<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    function installRun(steps, url, token, doneUrl) {
        return {
            steps, running: false, failed: false,
            async start() {
                this.running = true; this.failed = false;
                for (const step of this.steps) {
                    if (step.status === 'done') continue;
                    step.status = 'running'; step.message = null;
                    try {
                        const res = await fetch(url.replace('__KEY__', step.key), { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } });
                        const body = await res.json().catch(() => ({}));
                        step.status = res.ok && body.status === 'done' ? 'done' : 'failed';
                        step.message = body.message || (res.ok ? null : 'HTTP ' + res.status);
                    } catch (e) {
                        step.status = 'failed'; step.message = 'Bağlantı hatası: ' + e.message;
                    }
                    if (step.status === 'failed') { this.failed = true; this.running = false; return; }
                }
                window.location.href = doneUrl;
            },
        };
    }
</script>
@endsection
