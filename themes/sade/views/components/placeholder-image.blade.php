{{-- Görseli olmayan ürünler için tespih motifli yer tutucu --}}
<div {{ $attributes->merge(['class' => 'flex items-center justify-center bg-surface text-border']) }} aria-hidden="true">
    <svg viewBox="0 0 120 120" class="h-1/2 w-1/2" fill="none" stroke="currentColor" stroke-width="2">
        @for ($i = 0; $i < 16; $i++)
            @php($a = $i / 16 * 2 * M_PI)
            <circle cx="{{ 60 + 34 * cos($a) }}" cy="{{ 52 + 34 * sin($a) }}" r="5" fill="currentColor" opacity=".6" />
        @endfor
        <path d="M60 86 L60 104 M54 104 h12 M57 110 h6" stroke-linecap="round" />
    </svg>
</div>
