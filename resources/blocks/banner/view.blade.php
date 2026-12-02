@php($img = block_image($settings['image']))
<section class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
    <div class="relative overflow-hidden rounded-card bg-surface">
        @if ($img)<img src="{{ $img }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 size-full object-cover">@endif
        <div @class(['relative flex min-h-64 flex-col justify-center gap-3 p-8 sm:p-12', 'items-center text-center' => $settings['align'] === 'center', 'bg-gradient-to-r from-black/50 to-transparent text-white' => (bool) $img])>
            @if ($settings['title'])<h2 class="font-heading text-3xl font-semibold">{{ $settings['title'] }}</h2>@endif
            @if ($settings['text'])<p class="max-w-xl">{{ $settings['text'] }}</p>@endif
            @if ($settings['button_text'] && $settings['button_url'])<a href="{{ $settings['button_url'] }}" class="btn btn-primary w-fit">{{ $settings['button_text'] }}</a>@endif
        </div>
    </div>
</section>
