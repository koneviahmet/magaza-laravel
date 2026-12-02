<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>{{ store()->name() }} — {{ __('Bakımdayız') }}</title>
    @themeAssets
    @themeTokens
</head>
<body class="grid min-h-screen place-items-center bg-background p-6 text-center text-foreground">
    <div>
        <p class="font-heading text-3xl font-semibold">{{ store()->name() }}</p>
        <p class="mt-4 text-muted">{{ __('Kısa bir bakım çalışması yapıyoruz. Lütfen biraz sonra tekrar deneyin.') }}</p>
    </div>
</body>
</html>
