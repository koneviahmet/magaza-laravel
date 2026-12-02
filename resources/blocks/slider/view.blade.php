@php($slides = array_values(array_filter($settings['slides'], fn ($s) => $s['image'] || $s['title'])))
@if ($slides !== [])
<section class="mx-auto max-w-7xl px-4 py-6 sm:px-6" aria-roledescription="carousel" aria-label="{{ __('Öne çıkanlar') }}"
         x-data="{ i: 0, n: {{ count($slides) }}, t: null, go(k) { this.i = (k + this.n) % this.n }, start() { if ({{ $settings['autoplay'] ? 'true' : 'false' }} && ! window.matchMedia('(prefers-reduced-motion: reduce)').matches) this.t = setInterval(() => this.go(this.i + 1), 6000) }, stop() { clearInterval(this.t) } }"
         x-init="start()" @mouseenter="stop()" @mouseleave="start()" @focusin="stop()">
    <div class="relative overflow-hidden rounded-card bg-surface">
        @foreach ($slides as $k => $s)
            <div x-show="i === {{ $k }}" @if ($k > 0) x-cloak @endif class="relative flex min-h-72 items-center" role="group" aria-roledescription="slide" aria-label="{{ $k + 1 }} / {{ count($slides) }}">
                @if ($img = block_image($s['image']))<img src="{{ $img }}" alt="" @if ($k > 0) loading="lazy" @endif decoding="async" class="absolute inset-0 size-full object-cover">@endif
                <div @class(['relative flex flex-col gap-3 p-8 sm:p-12', 'text-white' => (bool) $img])>
                    @if ($s['title'])<h2 class="font-heading text-3xl font-semibold drop-shadow">{{ $s['title'] }}</h2>@endif
                    @if ($s['text'])<p class="drop-shadow">{{ $s['text'] }}</p>@endif
                    @if ($s['button_text'] && $s['button_url'])<a href="{{ $s['button_url'] }}" class="btn btn-primary w-fit">{{ $s['button_text'] }}</a>@endif
                </div>
            </div>
        @endforeach
        @if (count($slides) > 1)
            <button type="button" @click="go(i - 1)" class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-background/80 p-2" aria-label="{{ __('Önceki') }}">‹</button>
            <button type="button" @click="go(i + 1)" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-background/80 p-2" aria-label="{{ __('Sonraki') }}">›</button>
        @endif
    </div>
</section>
@endif
