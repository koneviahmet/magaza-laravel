<section class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-12 sm:px-6 md:grid-cols-2">
    <div>
        <h1 class="font-heading text-4xl font-semibold tracking-tight text-primary md:text-5xl">{{ $settings['title'] ?: store()->name() }}</h1>
        @if ($settings['text'])<p class="mt-4 text-lg text-muted">{{ $settings['text'] }}</p>@endif
        @if ($settings['button_text'] && $settings['button_url'])<a href="{{ $settings['button_url'] }}" class="btn btn-primary mt-6">{{ $settings['button_text'] }}</a>@endif
    </div>
    <div class="aspect-[4/3] overflow-hidden rounded-card bg-surface">
        @if ($img = block_image($settings['image']))
            <img src="{{ $img }}" alt="" decoding="async" fetchpriority="high" class="size-full object-cover">
        @else
            <x-theme::placeholder-image class="size-full" />
        @endif
    </div>
</section>
