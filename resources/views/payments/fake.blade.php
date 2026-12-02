<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Test ödeme sayfası</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        body { font-family: system-ui, sans-serif; background: #f4f4f5; display: grid; place-items: center; min-height: 100vh; margin: 0; }
        main { background: #fff; padding: 2rem; border-radius: .75rem; max-width: 26rem; box-shadow: 0 10px 30px rgba(0,0,0,.08); }
        .warn { background: #fef3c7; color: #92400e; padding: .6rem .8rem; border-radius: .5rem; font-size: .85rem; }
        button { width: 100%; padding: .8rem; border: 0; border-radius: .5rem; font-weight: 600; cursor: pointer; margin-top: .6rem; }
        .ok { background: #15803d; color: #fff; } .no { background: #e4e4e7; }
    </style>
</head>
<body>
<main>
    <p class="warn">⚠️ Bu bir <strong>test ödeme sayfasıdır</strong>; gerçek kart bilgisi girilmez ve para çekilmez. Canlı ortamda görünmez.</p>
    <h1 style="font-size:1.25rem">Sipariş {{ $payment->order->number }}</h1>
    <p>Ödenecek tutar: <strong>{{ $payment->amount->format() }}</strong></p>
    <form method="post" action="{{ $returnUrl }}">
        @foreach ($success as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <button class="ok" type="submit">Ödemeyi başarılı tamamla</button>
    </form>
    <form method="post" action="{{ $returnUrl }}">
        @foreach ($failure as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <button class="no" type="submit">Kart reddedildi (başarısız)</button>
    </form>
</main>
</body>
</html>
