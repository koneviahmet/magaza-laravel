@props(['products'])
@php
    $cols = match ((int) theme_setting('layout.product_grid', 4)) {
        2 => 'lg:grid-cols-2',
        3 => 'lg:grid-cols-3',
        default => 'lg:grid-cols-4',
    };
@endphp
<div {{ $attributes->merge(['class' => "grid grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-3 {$cols}"]) }}>
    @foreach ($products as $product)
        <x-theme::product-card :product="$product" />
    @endforeach
</div>
