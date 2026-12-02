{{-- Zarif hero: ortalanmış, serif, ince süsleme çizgileri --}}
<section class="border-b border-border">
    <div class="mx-auto flex max-w-4xl flex-col items-center gap-6 px-4 py-24 text-center sm:px-6 md:py-32">
        <span class="h-px w-16 bg-accent" aria-hidden="true"></span>
        <h1 class="font-heading text-5xl font-medium italic tracking-tight sm:text-6xl">{{ $settings['title'] ?? store()->name() }}</h1>
        @if (! empty($settings['subtitle']))
            <p class="max-w-xl text-lg text-muted">{{ $settings['subtitle'] }}</p>
        @endif
        @if (! empty($settings['button_text']))
            <a href="{{ url($settings['button_url'] ?? '/ara') }}" class="btn btn-outline mt-2 border-foreground px-8 uppercase tracking-[0.2em] text-sm">{{ $settings['button_text'] }}</a>
        @endif
        <span class="h-px w-16 bg-accent" aria-hidden="true"></span>
    </div>
</section>
