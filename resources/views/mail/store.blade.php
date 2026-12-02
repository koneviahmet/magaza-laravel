{{-- E-posta teması: Laravel varsayılanı + mağaza rengi (aktif temanın "Ana renk" ayarı). Satır içi stile çevrilir. --}}
@php
    $primary = '#292524';
    try {
        $value = theme_setting('colors.primary');
        $primary = is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $primary;
    } catch (\Throwable) {
    }
@endphp
{!! file_get_contents(resource_path('views/vendor/mail/html/themes/default.css')) !!}

body, body *:not(html):not(style):not(br):not(tr):not(code) { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; }
.header a { color: #1c1917; font-size: 20px; font-weight: 600; }
.header img.logo { height: 48px; max-height: 48px; width: auto; }
.button-primary, .button-blue { background-color: {{ $primary }}; border-bottom: 8px solid {{ $primary }}; border-left: 18px solid {{ $primary }}; border-right: 18px solid {{ $primary }}; border-top: 8px solid {{ $primary }}; }
a { color: {{ $primary }}; }
.order-table td, .order-table th { padding: 6px 0; font-size: 14px; }
.muted { color: #78716c; font-size: 13px; }
