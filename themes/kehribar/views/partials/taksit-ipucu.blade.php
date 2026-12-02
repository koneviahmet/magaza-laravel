@php($count = (int) theme_setting('promo.installments', 6))
@if ($count > 0)
    <p class="mt-2 text-sm text-accent">{{ __('Kredi kartına :n taksit seçenekleri ödeme adımında', ['n' => $count]) }}</p>
@endif
