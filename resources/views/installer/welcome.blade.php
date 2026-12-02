@extends('installer.layout')

@section('content')
<div class="i-card space-y-4 text-sm">
    <p>Bu sihirbaz sunucunuzu kontrol eder, veritabanını bağlar, mağaza bilgilerini ve yönetici hesabını alır, sonra kurulumu adım adım yapar. Yarıda kalırsa kaldığı yerden sürer.</p>
    <p>Güvenlik için kurulum yalnızca <strong>tek kullanımlık belirteçle</strong> açılır. Belirteci sunucuda şu komutla alın:</p>
    <pre class="overflow-x-auto rounded-md bg-stone-900 px-4 py-3 font-mono text-xs text-stone-100">php artisan store:install-token</pre>
    <form method="post" action="{{ route('installer.token') }}" class="space-y-3">
        @csrf
        <div>
            <label for="token" class="i-label">Kurulum belirteci</label>
            <input id="token" name="token" type="password" required autocomplete="off" autofocus class="i-input font-mono">
            @error('token')<p class="i-error">{{ $message }}</p>@enderror
        </div>
        <button class="i-btn">Devam</button>
    </form>
    <p class="text-xs text-stone-500">Yapay zekâ ajanı ya da betikle kurulum: <code>docs/INSTALL.md</code> (install.json ve kurulum API'si).</p>
</div>
@endsection
