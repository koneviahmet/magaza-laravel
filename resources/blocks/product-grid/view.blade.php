@php($cards = \App\Domain\Catalog\Queries\ProductQuery::block($settings['source'], $settings['category'], (int) $settings['limit']))
@if ($cards !== [])
<section class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
    @if ($settings['title'])<h2 class="font-heading text-2xl font-semibold">{{ $settings['title'] }}</h2>@endif
    <x-theme::product-grid :products="$cards" class="mt-6" />
</section>
@endif
