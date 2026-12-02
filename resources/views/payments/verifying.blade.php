<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="4;url={{ $orderUrl }}">
    <title>{{ __('Ödeme doğrulanıyor') }}</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f7f7f5;text-align:center;padding:1rem}</style>
</head>
<body>
    <main>
        <h1 style="font-size:1.25rem">{{ $failed ? __('Ödeme tamamlanamadı') : __('Ödemeniz doğrulanıyor…') }}</h1>
        <p>{{ __('Birkaç saniye içinde sipariş sayfanıza yönlendirileceksiniz.') }}</p>
        <p><a href="{{ $orderUrl }}">{{ __('Hemen git') }}</a></p>
    </main>
</body>
</html>
