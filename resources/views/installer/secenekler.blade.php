@extends('installer.layout')

@section('content')
<form method="post" action="{{ route('installer.save', 'secenekler') }}" class="space-y-6">
    @csrf
    <div class="i-card space-y-3 text-sm">
        <p class="font-semibold">Başlangıç verisi</p>
        <label class="flex items-center gap-2"><input type="checkbox" name="options[demo]" value="1" @checked(old('options.demo', $options['demo'] ?? false)) class="size-4"> Demo ürün ve kategoriler (deneme sitesi için; canlıda önerilmez)</label>
        @if ($hasCategories)
            <label class="flex items-center gap-2"><input type="checkbox" name="options[categories]" value="1" @checked(old('options.categories', $options['categories'] ?? true)) class="size-4"> Siteye özel kategori ağacını yükle (<code>sites/…/catalog/categories.php</code>)</label>
        @endif
    </div>
    <div class="i-card grid gap-4 sm:grid-cols-2">
        <p class="text-sm sm:col-span-2"><span class="font-semibold">E-posta (SMTP)</span> <span class="text-stone-500">— boş bırakabilirsiniz; sonra .env'den girilir. Parola yalnızca .env'e yazılır.</span></p>
        <div><label for="mail-host" class="i-label">SMTP sunucusu</label><input id="mail-host" name="mail[host]" value="{{ old('mail.host') }}" class="i-input">@error('mail.host')<p class="i-error">{{ $message }}</p>@enderror</div>
        <div><label for="mail-port" class="i-label">Port</label><input id="mail-port" name="mail[port]" type="number" value="{{ old('mail.port', 587) }}" class="i-input"></div>
        <div><label for="mail-username" class="i-label">Kullanıcı</label><input id="mail-username" name="mail[username]" value="{{ old('mail.username') }}" autocomplete="off" class="i-input"></div>
        <div><label for="mail-password" class="i-label">Parola</label><input id="mail-password" name="mail[password]" type="password" autocomplete="new-password" class="i-input"></div>
        <div><label for="mail-encryption" class="i-label">Şifreleme</label><select id="mail-encryption" name="mail[encryption]" class="i-input"><option value="tls">STARTTLS (587)</option><option value="ssl" @selected(old('mail.encryption') === 'ssl')>SSL/TLS (465)</option></select></div>
        <div><label for="mail-from" class="i-label">Gönderen adresi</label><input id="mail-from" name="mail[from]" type="email" value="{{ old('mail.from') }}" placeholder="siparis@alan-adi" class="i-input">@error('mail.from')<p class="i-error">{{ $message }}</p>@enderror</div>
        <p class="i-help sm:col-span-2">"Deneme e-postası gönder" yönetici adresinize bir ileti gönderir; başarısızsa ayarlar kaydedilmez.</p>
    </div>
    <div class="i-card grid gap-4 sm:grid-cols-2">
        <p class="text-sm sm:col-span-2"><span class="font-semibold">Bot koruması (Cloudflare Turnstile)</span> <span class="text-stone-500">— isteğe bağlı.</span></p>
        <div><label for="ts-site" class="i-label">Site anahtarı</label><input id="ts-site" name="turnstile[site_key]" value="{{ old('turnstile.site_key') }}" class="i-input font-mono"></div>
        <div><label for="ts-secret" class="i-label">Gizli anahtar</label><input id="ts-secret" name="turnstile[secret]" type="password" autocomplete="off" class="i-input font-mono">@error('turnstile.secret')<p class="i-error">{{ $message }}</p>@enderror</div>
    </div>
    <p class="text-sm text-stone-600">Ödeme sağlayıcısı anahtarları kurulumda <strong>alınmaz</strong>; kurulumdan sonra yönetim panelinden (Ayarlar → Ödeme) girilir.</p>
    <div class="flex flex-wrap gap-3">
        <button name="test_mail" value="1" class="i-btn-outline">Deneme e-postası gönder</button>
        <button class="i-btn">Kaydet ve devam</button>
    </div>
</form>
@endsection
