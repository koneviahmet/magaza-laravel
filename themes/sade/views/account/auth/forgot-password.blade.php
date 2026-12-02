@extends('theme::layouts.app')

@section('content')
@include('theme::account.auth._card', ['title' => __('Şifremi unuttum'), 'subtitle' => __('E-posta adresinizi girin; kayıtlıysa şifre sıfırlama bağlantısı göndereceğiz.')])
    <form method="post" action="{{ route('password.email') }}" class="mt-8 space-y-4">
        @csrf
        @include('theme::partials.field', ['name' => 'email', 'label' => __('E-posta'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email'])
@include('theme::partials.turnstile')
        <button class="btn btn-primary w-full">{{ __('Bağlantı gönder') }}</button>
    </form>
    <p class="mt-8 text-center text-sm"><a href="{{ route('login') }}" class="underline">{{ __('Girişe dön') }}</a></p>
</div>
@endsection
