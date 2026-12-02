@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'profile'])
    <h1 class="font-heading text-3xl font-semibold">{{ __('Bilgilerim') }}</h1>

    @if (session('status') === 'profile-information-updated')
        <p role="status" class="mt-4 text-sm text-success">{{ __('Bilgileriniz güncellendi.') }}</p>
    @elseif (session('status') === 'password-updated')
        <p role="status" class="mt-4 text-sm text-success">{{ __('Şifreniz değiştirildi. Diğer cihazlardaki oturumlar kapatıldı.') }}</p>
    @endif

    <section class="mt-8 rounded-card border border-border p-6" x-data="{ email: @js(old('email', $customer->email)) }">
        <h2 class="font-semibold">{{ __('Kişisel bilgiler') }}</h2>
        <form method="post" action="{{ route('user-profile-information.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf @method('PUT')
            @php($e = $errors->getBag('updateProfileInformation'))
            @foreach ([['first_name', __('Ad'), 'text', $customer->first_name], ['last_name', __('Soyad'), 'text', $customer->last_name], ['phone', __('Cep telefonu'), 'tel', $customer->phone]] as [$f, $l, $t, $v])
                <div>
                    <label for="{{ $f }}" class="block text-sm font-medium">{{ $l }}</label>
                    <input id="{{ $f }}" name="{{ $f }}" type="{{ $t }}" value="{{ old($f, $v) }}" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                    @if ($e->has($f))<p class="mt-1 text-xs text-danger">{{ $e->first($f) }}</p>@endif
                </div>
            @endforeach
            <div>
                <label for="email" class="block text-sm font-medium">{{ __('E-posta') }}</label>
                <input id="email" name="email" type="email" x-model="email" required class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                @if ($e->has('email'))<p class="mt-1 text-xs text-danger">{{ $e->first('email') }}</p>@endif
            </div>
            <div x-show="email !== @js($customer->email)" x-cloak class="sm:col-span-2">
                <label for="current_password_p" class="block text-sm font-medium">{{ __('E-posta değişikliği için mevcut şifreniz') }}</label>
                <input id="current_password_p" name="current_password" type="password" autocomplete="current-password" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                @if ($e->has('current_password'))<p class="mt-1 text-xs text-danger">{{ $e->first('current_password') }}</p>@endif
                <p class="mt-1 text-xs text-muted">{{ __('Yeni adresinize doğrulama bağlantısı gönderilir.') }}</p>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input type="hidden" name="marketing" value="0">
                <input type="checkbox" name="marketing" value="1" @checked(old('marketing', $customer->marketing_opt_in_at !== null)) class="size-4 accent-[var(--color-primary)]"> {{ __('Kampanya e-postaları almak istiyorum') }}
            </label>
            <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('Kaydet') }}</button></div>
        </form>
    </section>

    <section class="mt-8 rounded-card border border-border p-6">
        <h2 class="font-semibold">{{ __('Şifre değiştir') }}</h2>
        @php($p = $errors->getBag('updatePassword'))
        <form method="post" action="{{ route('user-password.update') }}" class="mt-4 grid gap-4 sm:grid-cols-3">
            @csrf @method('PUT')
            @foreach ([['current_password', __('Mevcut şifre'), 'current-password'], ['password', __('Yeni şifre'), 'new-password'], ['password_confirmation', __('Yeni şifre (tekrar)'), 'new-password']] as [$f, $l, $ac])
                <div>
                    <label for="pw-{{ $f }}" class="block text-sm font-medium">{{ $l }}</label>
                    <input id="pw-{{ $f }}" name="{{ $f }}" type="password" required autocomplete="{{ $ac }}" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                    @if ($p->has($f))<p class="mt-1 text-xs text-danger">{{ $p->first($f) }}</p>@endif
                </div>
            @endforeach
            <div class="sm:col-span-3"><button class="btn btn-primary">{{ __('Şifreyi değiştir') }}</button></div>
        </form>
    </section>
@include('theme::account._end')
@endsection
