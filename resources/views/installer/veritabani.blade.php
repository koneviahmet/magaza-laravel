@extends('installer.layout')

@section('content')
<form method="post" action="{{ route('installer.save', 'veritabani') }}" class="space-y-6" x-data="{ redis: {{ old('redis.enabled', $redis !== null ? 1 : 0) ? 'true' : 'false' }} }">
    @csrf
    <div class="i-card grid gap-4 sm:grid-cols-2">
        <p class="text-sm text-stone-600 sm:col-span-2">MySQL / MariaDB. Bağlantı denendikten sonra bilgiler <code>.env</code> dosyasına yazılır; parola başka hiçbir yerde saklanmaz.</p>
        <div><label for="db-host" class="i-label">Sunucu</label><input id="db-host" name="db[host]" value="{{ old('db.host', $db['host'] ?? '127.0.0.1') }}" required class="i-input">@error('db.host')<p class="i-error">{{ $message }}</p>@enderror</div>
        <div><label for="db-port" class="i-label">Port</label><input id="db-port" name="db[port]" type="number" value="{{ old('db.port', $db['port'] ?? 3306) }}" required class="i-input"></div>
        <div><label for="db-database" class="i-label">Veritabanı adı</label><input id="db-database" name="db[database]" value="{{ old('db.database', $db['database'] ?? '') }}" required pattern="[A-Za-z0-9_]{1,64}" class="i-input">@error('db.database')<p class="i-error">{{ $message }}</p>@enderror</div>
        <div><label for="db-username" class="i-label">Kullanıcı</label><input id="db-username" name="db[username]" value="{{ old('db.username', $db['username'] ?? '') }}" required autocomplete="off" class="i-input"></div>
        <div class="sm:col-span-2"><label for="db-password" class="i-label">Parola</label><input id="db-password" name="db[password]" type="password" autocomplete="new-password" class="i-input"></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="db[create]" value="1" class="size-4"> Veritabanı yoksa oluştur (kullanıcının yetkisi varsa)</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="db[allow_nonempty]" value="1" class="size-4"> Dolu veritabanına kur (dikkat)</label>
    </div>
    <div class="i-card space-y-4">
        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="redis[enabled]" value="1" x-model="redis" class="size-4"> Redis kullan (önerilir: oturum, önbellek, kuyruk)</label>
        <p class="i-help" x-show="! redis">Redis yoksa oturum ve önbellek dosyada, kuyruk veritabanında çalışır. Canlıda Redis önerilir (store:doctor uyarır).</p>
        <div class="grid gap-4 sm:grid-cols-3" x-show="redis" x-cloak>
            <div><label for="redis-host" class="i-label">Redis sunucusu</label><input id="redis-host" name="redis[host]" value="{{ old('redis.host', $redis['host'] ?? '127.0.0.1') }}" class="i-input">@error('redis.host')<p class="i-error">{{ $message }}</p>@enderror</div>
            <div><label for="redis-port" class="i-label">Port</label><input id="redis-port" name="redis[port]" type="number" value="{{ old('redis.port', $redis['port'] ?? 6379) }}" class="i-input"></div>
            <div><label for="redis-password" class="i-label">Parola</label><input id="redis-password" name="redis[password]" type="password" autocomplete="new-password" class="i-input"></div>
        </div>
    </div>
    <button class="i-btn">Bağlantıyı dene ve kaydet</button>
</form>
@endsection
