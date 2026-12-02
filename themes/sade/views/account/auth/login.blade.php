@extends('theme::layouts.app')

@section('content')
@include('theme::account.auth._card', ['title' => __('Giriş yap'), 'subtitle' => __('Siparişlerinizi takip edin, adreslerinizi kaydedin.')])
    <form method="post" action="{{ route('login.store') }}" class="mt-8 space-y-4">
        @csrf
        @include('theme::partials.field', ['name' => 'email', 'label' => __('E-posta'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email'])
        @include('theme::partials.field', ['name' => 'password', 'label' => __('Şifre'), 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password'])
        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="size-4 accent-[var(--color-primary)]"> {{ __('Beni hatırla') }}</label>
            <a href="{{ route('password.request') }}" class="underline">{{ __('Şifremi unuttum') }}</a>
        </div>
        <button class="btn btn-primary w-full">{{ __('Giriş yap') }}</button>
    </form>
    @if (Route::has('register') && app(\App\Settings\CustomerSettings::class)->registration_enabled)
        <p class="mt-8 text-center text-sm text-muted">{{ __('Hesabınız yok mu?') }} <a href="{{ route('register') }}" class="font-medium text-foreground underline">{{ __('Üye olun') }}</a></p>
    @endif
    <p class="mt-3 text-center text-sm text-muted"><a href="{{ route('store.order.lookup') }}" class="underline">{{ __('Üye olmadan verdiğiniz siparişi sorgulayın') }}</a></p>
</div>
@endsection
