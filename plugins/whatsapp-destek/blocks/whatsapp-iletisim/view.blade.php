@php($url = \Plugins\WhatsappDestek\Plugin::link((string) plugin_setting('whatsapp-destek.phone', ''), (string) plugin_setting('whatsapp-destek.message', '')))
@if ($url)
    <section class="mx-auto max-w-3xl px-4 py-10 text-center">
        <h2 class="font-heading text-2xl font-semibold">{{ $settings['title'] }}</h2>
        @if ($settings['text'])<p class="mt-2 text-muted">{{ $settings['text'] }}</p>@endif
        <a href="{{ $url }}" target="_blank" rel="noopener nofollow" class="btn btn-primary mt-5">{{ $settings['button_text'] }}</a>
    </section>
@endif
