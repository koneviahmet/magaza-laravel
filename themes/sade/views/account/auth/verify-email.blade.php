@extends('theme::layouts.app')

@section('content')
@include('theme::account.auth._card', ['title' => __('E-postanızı doğrulayın'), 'subtitle' => __('Siparişlerinizi görebilmeniz için e-posta adresinizi doğrulamanız gerekiyor. Gelen kutunuzdaki bağlantıya tıklayın.')])
    @if (session('status') === 'verification-link-sent')
        <p role="status" class="mt-4 text-sm text-success">{{ __('Yeni doğrulama bağlantısı gönderildi.') }}</p>
    @endif
    <form method="post" action="{{ route('verification.send') }}" class="mt-8">
        @csrf
        <button class="btn btn-primary w-full">{{ __('Bağlantıyı tekrar gönder') }}</button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('store.account.dashboard') }}" class="underline">{{ __('Hesabıma dön') }}</a></p>
</div>
@endsection
