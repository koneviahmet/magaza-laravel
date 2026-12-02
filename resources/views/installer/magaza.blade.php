@extends('installer.layout')

@section('content')
<form method="post" action="{{ route('installer.save', 'magaza') }}" class="i-card grid gap-4 sm:grid-cols-2"
      x-data="{ name: @js(old('site.name', $site['name'] ?? '')), code: @js(old('site.code', $site['code'] ?? '')), prefix: @js(old('site.prefix', $site['prefix'] ?? '')), touched: {{ filled($site['code'] ?? null) ? 'true' : 'false' }},
                suggest() { if (this.touched) return; const s = this.name.toLocaleLowerCase('tr').replace(/ğ/g,'g').replace(/ü/g,'u').replace(/ş/g,'s').replace(/ı/g,'i').replace(/ö/g,'o').replace(/ç/g,'c').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0, 20); this.code = s; this.prefix = s.replace(/[^a-z]/g,'').slice(0,3).toUpperCase(); } }">
    @csrf
    <div class="sm:col-span-2"><label for="site-name" class="i-label">Mağaza adı</label><input id="site-name" name="site[name]" x-model="name" @input="suggest()" required maxlength="100" class="i-input">@error('site.name')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div><label for="site-code" class="i-label">Site kodu</label><input id="site-code" name="site[code]" x-model="code" @input="touched = true" required pattern="[a-z0-9][a-z0-9-]{1,19}" class="i-input font-mono"><p class="i-help">Küçük harf, rakam, tire. Önbellek ve <code>sites/{kod}</code> klasörü için.</p>@error('site.code')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div><label for="site-prefix" class="i-label">Sipariş numarası öneki</label><input id="site-prefix" name="site[prefix]" x-model="prefix" required pattern="[A-Z0-9]{2,6}" class="i-input font-mono"><p class="i-help">Örn. TSB → TSB-2026-000001</p>@error('site.prefix')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div class="sm:col-span-2"><label for="site-url" class="i-label">Site adresi</label><input id="site-url" name="site[url]" type="url" value="{{ old('site.url', $site['url'] ?? '') }}" required class="i-input">@error('site.url')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div><label for="site-currency" class="i-label">Para birimi</label>
        <select id="site-currency" name="site[currency]" class="i-input">@foreach ($currencies as $c)<option value="{{ $c->value }}" @selected(old('site.currency', $site['currency'] ?? 'TRY') === $c->value)>{{ $c->value }}</option>@endforeach</select></div>
    <div><label for="site-locales" class="i-label">Diller</label><input id="site-locales" name="site[locales]" value="{{ old('site.locales', $site['locales'] ?? 'tr') }}" required pattern="[a-z]{2}(,[a-z]{2})*" class="i-input"><p class="i-help">Virgülle: tr veya tr,en</p></div>
    <div class="sm:col-span-2"><button class="i-btn">Kaydet ve devam</button></div>
</form>
@endsection
