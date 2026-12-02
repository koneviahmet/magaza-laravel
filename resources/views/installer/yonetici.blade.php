@extends('installer.layout')

@section('content')
<form method="post" action="{{ route('installer.save', 'yonetici') }}" class="i-card grid gap-4 sm:grid-cols-2">
    @csrf
    <p class="text-sm text-stone-600 sm:col-span-2">Süper Admin hesabı. İlk girişte iki adımlı doğrulama kurulur. Parola en az 12 karakter; büyük-küçük harf ve rakam içermeli.</p>
    <div><label for="admin-name" class="i-label">Ad soyad</label><input id="admin-name" name="admin[name]" value="{{ old('admin.name', $admin['name'] ?? '') }}" required maxlength="100" autocomplete="name" class="i-input">@error('admin.name')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div><label for="admin-email" class="i-label">E-posta</label><input id="admin-email" name="admin[email]" type="email" value="{{ old('admin.email', $admin['email'] ?? '') }}" required autocomplete="email" class="i-input">@error('admin.email')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div><label for="admin-password" class="i-label">Parola</label><input id="admin-password" name="admin[password]" type="password" required minlength="12" autocomplete="new-password" class="i-input">@error('admin.password')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div><label for="admin-password_confirmation" class="i-label">Parola (tekrar)</label><input id="admin-password_confirmation" name="admin[password_confirmation]" type="password" required autocomplete="new-password" class="i-input"></div>
    <div class="sm:col-span-2"><label for="admin-path" class="i-label">Yönetim paneli yolu</label>
        <div class="mt-1 flex items-center gap-1 text-sm"><span class="text-stone-500">/</span><input id="admin-path" name="admin[path]" value="{{ old('admin.path', $admin['path'] ?? $suggestedPath) }}" required pattern="[a-z0-9][a-z0-9-]{2,40}" class="i-input mt-0 font-mono"></div>
        <p class="i-help">Tahmin edilmesi zor bir yol saldırı yüzeyini küçültür. Not alın.</p>@error('admin.path')<p class="i-error">{{ $message }}</p>@enderror</div>
    <div class="sm:col-span-2"><button class="i-btn">Kaydet ve devam</button></div>
</form>
@endsection
