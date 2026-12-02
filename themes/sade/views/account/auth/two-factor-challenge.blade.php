@extends('theme::layouts.app')

@section('content')
@include('theme::account.auth._card', ['title' => __('İki adımlı doğrulama'), 'subtitle' => __('Doğrulama uygulamanızdaki 6 haneli kodu girin.')])
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }" class="mt-8">
        <form method="post" action="{{ route('two-factor.login.store') }}" class="space-y-4">
            @csrf
            <div x-show="! recovery">
                <label for="code" class="block text-sm font-medium">{{ __('Doğrulama kodu') }}</label>
                <input id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" autofocus
                       :disabled="recovery" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2 font-mono tracking-widest">
            </div>
            <div x-show="recovery" x-cloak>
                <label for="recovery_code" class="block text-sm font-medium">{{ __('Kurtarma kodu') }}</label>
                <input id="recovery_code" name="recovery_code" autocomplete="off" maxlength="40"
                       :disabled="! recovery" disabled class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2 font-mono">
            </div>
            @if ($errors->has('code') || $errors->has('recovery_code'))
                <p role="alert" class="text-sm text-danger">{{ __('Kod doğrulanamadı. Tekrar deneyin.') }}</p>
            @endif
            <button class="btn btn-primary w-full">{{ __('Doğrula ve giriş yap') }}</button>
        </form>
        <button type="button" class="mt-4 w-full text-center text-sm underline" @click="recovery = ! recovery"
                x-text="recovery ? '{{ __('Doğrulama koduyla gir') }}' : '{{ __('Telefonuma erişemiyorum — kurtarma koduyla gir') }}'">{{ __('Telefonuma erişemiyorum — kurtarma koduyla gir') }}</button>
    </div>
</div>
@endsection
