{{--
    Analitik ve pazarlama etiketleri — YALNIZCA çerez onayı varsa yüklenir (Faz 13 bandı `cookie_consent` çerezini yazar).
    Onay yoksa hiçbir üçüncü taraf betiği yüklenmez. Kimlikler biçim doğrulamasından geçer (betik enjeksiyonu yok).
--}}
@php
    $m = app(\App\Settings\MarketingSettings::class);
    $consent = \App\Support\Consent::current();
    $ga4 = $m->ga4_measurement_id && preg_match('/^G-[A-Z0-9]{4,12}$/', $m->ga4_measurement_id) ? $m->ga4_measurement_id : null;
    $gtm = $m->gtm_container_id && preg_match('/^GTM-[A-Z0-9]{4,10}$/', $m->gtm_container_id) ? $m->gtm_container_id : null;
    $pixel = $m->meta_pixel_id && preg_match('/^\d{6,20}$/', $m->meta_pixel_id) ? $m->meta_pixel_id : null;
@endphp
@if ($consent['analytics'] && ($ga4 || $gtm))
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('consent', 'default', {
            analytics_storage: 'granted',
            ad_storage: @js($consent['marketing'] ? 'granted' : 'denied'),
            ad_user_data: @js($consent['marketing'] ? 'granted' : 'denied'),
            ad_personalization: @js($consent['marketing'] ? 'granted' : 'denied'),
        });
    </script>
    @if ($gtm)
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',@js($gtm));</script>
    @elseif ($ga4)
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4 }}"></script>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">gtag('js', new Date()); gtag('config', @js($ga4));</script>
    @endif
@endif
@if ($consent['marketing'] && $pixel)
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init', @js($pixel));fbq('track','PageView');</script>
@endif
