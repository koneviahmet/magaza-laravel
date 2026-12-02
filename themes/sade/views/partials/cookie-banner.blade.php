{{--
    Çerez onay bandı. "Tümünü kabul et" ve "Tümünü reddet" eşit görünürlükte; zorunlu dışı çerezler onaysız yüklenmez.
    Karar verilmemişse veya çerez politikası yeni sürüme geçtiyse gösterilir. Alt bilgideki "Çerez ayarları" yeniden açar.
--}}
@php($consent = \App\Support\Consent::current())
<div x-data="{ open: @js(! $consent['decided']), prefs: false }" x-on:open-cookie-settings.window="open = true; prefs = true"
     x-show="open" x-cloak role="dialog" aria-modal="false" aria-labelledby="cookie-title"
     class="fixed inset-x-0 bottom-0 z-50 border-t border-border bg-background p-4 shadow-2xl sm:inset-x-auto sm:bottom-4 sm:left-4 sm:max-w-md sm:rounded-card sm:border">
    <form method="post" action="{{ route('store.cookies.save') }}" class="text-sm">
        @csrf
        <p id="cookie-title" class="font-semibold">{{ __('Çerez tercihleriniz') }}</p>
        <p class="mt-1 text-muted">
            {{ __('Sitenin çalışması için zorunlu çerezleri kullanıyoruz. İzin verirseniz ziyaretleri ölçmek ve size uygun reklam göstermek için ek çerezler de kullanırız.') }}
            @if ($policy = \App\Domain\Legal\Enums\LegalDocumentType::CookiePolicy->slug())
                @if (\App\Domain\Legal\Actions\LegalDocumentActions::current(\App\Domain\Legal\Enums\LegalDocumentType::CookiePolicy))
                    <a href="{{ route('store.legal', $policy) }}" class="underline">{{ __('Çerez politikası') }}</a>
                @endif
            @endif
        </p>

        <fieldset x-show="prefs" x-cloak class="mt-3 space-y-2 rounded-card bg-surface p-3">
            <legend class="sr-only">{{ __('Kategoriler') }}</legend>
            <label class="flex items-center justify-between gap-3"><span>{{ __('Zorunlu') }} <span class="block text-xs text-muted">{{ __('Oturum, sepet, güvenlik — kapatılamaz') }}</span></span><input type="checkbox" checked disabled class="size-4"></label>
            <label class="flex items-center justify-between gap-3"><span>{{ __('Analitik') }} <span class="block text-xs text-muted">{{ __('Ziyaret istatistikleri') }}</span></span><input type="checkbox" name="analytics" value="1" @checked($consent['analytics']) class="size-4 accent-[var(--color-primary)]"></label>
            <label class="flex items-center justify-between gap-3"><span>{{ __('Pazarlama') }} <span class="block text-xs text-muted">{{ __('Kişiselleştirilmiş reklam') }}</span></span><input type="checkbox" name="marketing" value="1" @checked($consent['marketing']) class="size-4 accent-[var(--color-primary)]"></label>
        </fieldset>

        <div class="mt-4 grid grid-cols-2 gap-2">
            <button name="choice" value="none" class="btn btn-outline">{{ __('Tümünü reddet') }}</button>
            <button name="choice" value="all" class="btn btn-outline">{{ __('Tümünü kabul et') }}</button>
            <button type="button" x-show="! prefs" @click="prefs = true" class="col-span-2 text-xs underline">{{ __('Tercihleri yönet') }}</button>
            <button x-show="prefs" x-cloak name="choice" value="custom" class="btn btn-primary col-span-2">{{ __('Seçimlerimi kaydet') }}</button>
        </div>
    </form>
</div>
