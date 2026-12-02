@php($items = array_values(array_filter($settings['items'], fn ($i) => $i['q'] && $i['a'])))
@if ($items !== [])
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
    @if ($settings['title'])<h2 class="font-heading text-2xl font-semibold">{{ $settings['title'] }}</h2>@endif
    <div class="mt-6 divide-y divide-border border-y border-border">
        @foreach ($items as $item)
            <details class="group py-4">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium">{{ $item['q'] }}<span class="transition group-open:rotate-45" aria-hidden="true">+</span></summary>
                <p class="mt-3 whitespace-pre-line text-muted">{{ $item['a'] }}</p>
            </details>
        @endforeach
    </div>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($i) => ['@type' => 'Question', 'name' => $i['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $i['a']]], $items)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
</section>
@endif
