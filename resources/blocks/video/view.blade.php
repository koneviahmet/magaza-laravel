@php
    $src = null;
    if ($settings['url'] && preg_match('#^https://(?:www\.)?(?:youtube\.com/watch\?v=|youtu\.be/)([A-Za-z0-9_-]{11})#', $settings['url'], $m)) { $src = 'https://www.youtube-nocookie.com/embed/'.$m[1].'?autoplay=1'; }
    elseif ($settings['url'] && preg_match('#^https://(?:www\.)?vimeo\.com/(\d{5,12})#', $settings['url'], $m)) { $src = 'https://player.vimeo.com/video/'.$m[1].'?autoplay=1&dnt=1'; }
@endphp
@if ($src)
<section class="mx-auto max-w-4xl px-4 py-8 sm:px-6" x-data="{ on: false }">
    @if ($settings['title'])<h2 class="mb-4 font-heading text-2xl font-semibold">{{ $settings['title'] }}</h2>@endif
    <div class="relative aspect-video overflow-hidden rounded-card bg-black">
        <button type="button" x-show="! on" @click="on = true" class="absolute inset-0 flex items-center justify-center text-white" aria-label="{{ __('Videoyu oynat') }}">
            <span class="flex size-16 items-center justify-center rounded-full bg-white/20 text-3xl" aria-hidden="true">▶</span>
        </button>
        <template x-if="on"><iframe src="{{ $src }}" title="{{ $settings['title'] ?: __('Video') }}" class="absolute inset-0 size-full" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></template>
    </div>
    <p class="mt-2 text-xs text-muted">{{ __('Oynattığınızda video sağlayıcısına bağlanılır.') }}</p>
</section>
@endif
