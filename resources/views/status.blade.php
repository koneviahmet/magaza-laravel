<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $store->name() }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-50 text-stone-800 antialiased">
    <div class="mx-auto max-w-5xl px-5 py-12 sm:py-16">

        <header class="mb-12">
            <p class="text-sm font-medium tracking-wide text-amber-700 uppercase">Altyapı önizlemesi</p>
            <h1 class="mt-2 text-4xl font-semibold tracking-tight text-stone-900 sm:text-5xl">{{ $store->name() }}</h1>
            <p class="mt-3 max-w-2xl text-lg text-stone-600">
                {{ $store->tagline() ?? 'Mağaza altyapısı kuruluyor. Bu sayfa geçicidir; vitrin teması Faz 5\'te gelecek.' }}
            </p>
        </header>

        <div class="grid gap-6 lg:grid-cols-3">

            <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm lg:col-span-2">
                <h2 class="text-base font-semibold text-stone-900">Mağaza ayarları</h2>
                <p class="mt-1 text-sm text-stone-500">Veritabanındaki ayarlardan okunuyor (Faz 3'te yönetim panelinden düzenlenecek).</p>
                <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
                    @foreach ([
                        'Site kodu' => $store->code(),
                        'Tema' => $store->theme(),
                        'Para birimi' => $store->currency()->label().' ('.$store->currency()->symbol().')',
                        'Dil' => implode(', ', $store->locales()),
                        'Saat dilimi' => config('app.timezone'),
                        'Fiyatlar' => $store->pricesIncludeVat() ? 'KDV dahil' : 'KDV hariç',
                        'Varsayılan KDV' => '%'.$commerce->default_vat_rate,
                        'Sipariş öneki' => $store->orderPrefix().'-'.now()->year.'-000001',
                        'Yönetim yolu' => '/'.$store->adminPath(),
                    ] as $label => $value)
                        <div>
                            <dt class="text-stone-500">{{ $label }}</dt>
                            <dd class="mt-0.5 font-medium text-stone-900">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-stone-900">Fiyat hesaplama</h2>
                <p class="mt-1 text-sm text-stone-500">Kuruş hassasiyetinde, float kullanmadan.</p>
                <ul class="mt-5 divide-y divide-stone-100 text-sm">
                    @foreach ($samplePrices as $name => $price)
                        @php($vat = \App\Domain\Shared\Tax\VatCalculator::vatFromGross($price, $commerce->default_vat_rate))
                        <li class="flex items-baseline justify-between py-2.5">
                            <span>{{ $name }}</span>
                            <span class="text-right">
                                <span class="font-semibold text-stone-900">{{ $price->format() }}</span>
                                <span class="block text-xs text-stone-500">KDV: {{ $vat->format() }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($showDetails)
                <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-stone-900">Servisler</h2>
                    <ul class="mt-5 space-y-3 text-sm">
                        @foreach ($checks as $name => $check)
                            <li class="flex items-start gap-3">
                                <span @class([
                                    'mt-1.5 size-2 shrink-0 rounded-full',
                                    'bg-emerald-500' => $check['ok'],
                                    'bg-red-500' => ! $check['ok'],
                                ])></span>
                                <span>
                                    <span class="font-medium text-stone-900">{{ $name }}</span>
                                    <span class="block text-stone-500">{{ $check['detail'] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm lg:col-span-2">
                    <h2 class="text-base font-semibold text-stone-900">Geliştirme planı</h2>
                    <p class="mt-1 text-sm text-stone-500"><code>docs/PLAN.md</code> dosyasından canlı okunuyor.</p>
                    <ol class="mt-5 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                        @foreach ($phases as $phase)
                            @php($done = str_contains($phase['status'], '✅'))
                            @php($active = str_contains($phase['status'], '🟡'))
                            <li class="flex items-center gap-3">
                                <span @class([
                                    'flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                                    'bg-emerald-100 text-emerald-800' => $done,
                                    'bg-amber-100 text-amber-800' => $active,
                                    'bg-stone-100 text-stone-500' => ! $done && ! $active,
                                ])>{{ $phase['no'] }}</span>
                                <span @class(['text-stone-900' => $done || $active, 'text-stone-500' => ! $done && ! $active])>{{ $phase['title'] }}</span>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        <footer class="mt-12 text-sm text-stone-400">
            Laravel {{ app()->version() }} · PHP {{ PHP_VERSION }}
        </footer>
    </div>
</body>
</html>
