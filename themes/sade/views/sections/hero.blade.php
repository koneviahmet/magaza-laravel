{{-- Bölüm: hero — ayarlar: title, subtitle, button_text, button_url --}}
<section class="bg-surface">
    <div class="mx-auto flex max-w-7xl flex-col items-start gap-6 px-4 py-20 sm:px-6 md:py-28">
        <h1 class="max-w-2xl font-heading text-4xl font-semibold tracking-tight sm:text-5xl">{{ $settings['title'] ?? store()->name() }}</h1>
        @if (! empty($settings['subtitle']))
            <p class="max-w-xl text-lg text-muted">{{ $settings['subtitle'] }}</p>
        @endif
        @if (! empty($settings['button_text']))
            <a href="{{ url($settings['button_url'] ?? '/ara') }}" class="btn btn-primary">{{ $settings['button_text'] }}</a>
        @endif
    </div>
</section>
