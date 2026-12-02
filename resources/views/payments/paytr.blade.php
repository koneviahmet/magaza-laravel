<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Güvenli ödeme — {{ store()->name() }}</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">body{font-family:system-ui,sans-serif;margin:0;background:#f7f7f5;color:#1c1917} header{padding:1rem;text-align:center;border-bottom:1px solid #e7e5e4;background:#fff} main{max-width:48rem;margin:1rem auto;padding:0 1rem}</style>
</head>
<body>
    <header>
        <strong>{{ store()->name() }}</strong> — {{ __('Sipariş') }} {{ $payment->order->number }} · {{ $payment->amount->format() }}
    </header>
    <main>
        {{-- PayTR iFrame API (dev.paytr.com): iframeResizer + güvenli ödeme sayfası --}}
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" src="https://www.paytr.com/js/iframeResizer.min.js"></script>
        <iframe src="{{ $iframeUrl }}" id="paytriframe" title="{{ __('PayTR güvenli ödeme') }}" frameborder="0" scrolling="no" style="width: 100%;"></iframe>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">iFrameResize({}, '#paytriframe');</script>
    </main>
</body>
</html>
