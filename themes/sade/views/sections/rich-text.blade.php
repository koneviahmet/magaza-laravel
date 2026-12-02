{{-- Bölüm: metin — ayarlar: title, text (düz metin) --}}
<section class="mx-auto max-w-3xl px-4 py-14 text-center sm:px-6">
    @if (! empty($settings['title']))<h2 class="font-heading text-2xl font-semibold">{{ $settings['title'] }}</h2>@endif
    @if (! empty($settings['text']))<p class="mt-4 whitespace-pre-line text-muted">{{ $settings['text'] }}</p>@endif
</section>
