@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'security'])
    <h1 class="font-heading text-3xl font-semibold">{{ __('Hesap güvenliği') }}</h1>

    <section class="mt-8 rounded-card border border-border p-6 text-sm" aria-labelledby="iki-adim">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="iki-adim" class="font-semibold">{{ __('İki adımlı doğrulama') }}</h2>
            <span @class(['rounded-button px-2 py-0.5 text-xs font-semibold', 'bg-success/10 text-success' => $enabled, 'bg-surface text-muted' => ! $enabled])>
                {{ $enabled ? __('Açık') : ($pending ? __('Kurulum bekliyor') : __('Kapalı')) }}
            </span>
        </div>
        <p class="mt-2 text-muted">{{ __('Açıkken girişte şifrenize ek olarak telefonunuzdaki doğrulama uygulamasının (Google Authenticator, Microsoft Authenticator, 1Password vb.) ürettiği 6 haneli kod istenir.') }}</p>

        @if ($status === 'two-factor-authentication-disabled')
            <p role="status" class="mt-4 text-success">{{ __('İki adımlı doğrulama kapatıldı.') }}</p>
        @endif

        @if ($pending)
            <div class="mt-6 space-y-6">
                <div>
                    <p><span class="font-semibold">1.</span> {{ __('Doğrulama uygulamanızla bu QR kodunu tarayın:') }}</p>
                    <div class="mt-3 w-fit rounded-card bg-white p-3 [&_svg]:block [&_svg]:size-44" aria-hidden="true">{!! $qrSvg !!}</div>
                    <p class="mt-2 text-muted">{{ __('Tarayamıyorsanız bu anahtarı elle girin:') }} <code class="select-all font-mono text-foreground">{{ $secretKey }}</code></p>
                </div>
                <div>
                    <p><span class="font-semibold">2.</span> {{ __('Uygulamanın gösterdiği 6 haneli kodu girin:') }}</p>
                    <form method="post" action="{{ route('two-factor.confirm') }}" class="mt-3 flex max-w-sm gap-2">
                        @csrf
                        <label for="tfa-code" class="sr-only">{{ __('Doğrulama kodu') }}</label>
                        <input id="tfa-code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required
                               class="min-w-0 flex-1 rounded-button border border-border bg-background px-3 py-2 font-mono tracking-widest">
                        <button class="btn btn-primary">{{ __('Onayla ve aç') }}</button>
                    </form>
                    @error('code', 'confirmTwoFactorAuthentication')<p role="alert" class="mt-2 text-danger">{{ __('Kod hatalı veya süresi geçmiş. Telefonunuzun saatinin doğru olduğundan emin olup tekrar deneyin.') }}</p>@enderror
                </div>
            </div>
            <form method="post" action="{{ route('two-factor.disable') }}" class="mt-6">@csrf @method('DELETE')
                <button class="text-sm text-muted underline">{{ __('Kurulumu iptal et') }}</button>
            </form>
        @elseif ($enabled)
            @if ($recoveryCodes !== [])
                <div class="mt-6 rounded-card border border-warning bg-surface p-4" role="status">
                    <p class="font-semibold">{{ __('Kurtarma kodlarınız — şimdi kaydedin') }}</p>
                    <p class="mt-1 text-muted">{{ __('Telefonunuza erişemezseniz bu kodlardan biriyle giriş yapabilirsiniz. Her kod bir kez kullanılır. Bu kodlar bir daha gösterilmez.') }}</p>
                    <ul class="mt-3 grid grid-cols-2 gap-1 font-mono text-sm">
                        @foreach ($recoveryCodes as $code)<li class="select-all">{{ $code }}</li>@endforeach
                    </ul>
                </div>
            @endif
            <div class="mt-6 flex flex-wrap gap-3">
                <form method="post" action="{{ route('two-factor.regenerate-recovery-codes') }}">@csrf
                    <button class="btn btn-outline">{{ __('Yeni kurtarma kodları oluştur') }}</button>
                </form>
                <form method="post" action="{{ route('two-factor.disable') }}">@csrf @method('DELETE')
                    <button class="btn btn-outline text-danger">{{ __('İki adımlı doğrulamayı kapat') }}</button>
                </form>
            </div>
        @else
            <form method="post" action="{{ route('two-factor.enable') }}" class="mt-6">@csrf
                <button class="btn btn-primary">{{ __('İki adımlı doğrulamayı aç') }}</button>
            </form>
        @endif
    </section>
@include('theme::account._end')
@endsection
