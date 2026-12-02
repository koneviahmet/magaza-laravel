@if ($settings['ends_at'] && \Illuminate\Support\Carbon::parse($settings['ends_at'])->isFuture())
<section class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-center justify-center gap-4 rounded-card bg-primary px-6 py-5 text-on-primary"
         x-data="{ end: {{ \Illuminate\Support\Carbon::parse($settings['ends_at'])->getTimestampMs() }}, left: '', tick() { const s = Math.max(0, Math.floor((this.end - Date.now()) / 1000)); const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60), x = s % 60; this.left = (d ? d + 'g ' : '') + String(h).padStart(2,'0') + ':' + String(m).padStart(2,'0') + ':' + String(x).padStart(2,'0'); if (s === 0) $el.closest('.block').remove(); } }"
         x-init="tick(); setInterval(() => tick(), 1000)">
        <p class="font-semibold">{{ $settings['title'] }}</p>
        <p class="font-mono text-xl tabular-nums" x-text="left" aria-live="off">{{ \Illuminate\Support\Carbon::parse($settings['ends_at'])->diffForHumans() }}</p>
        @if ($settings['button_text'] && $settings['button_url'])<a href="{{ $settings['button_url'] }}" class="btn bg-background text-foreground">{{ $settings['button_text'] }}</a>@endif
    </div>
</section>
@endif
