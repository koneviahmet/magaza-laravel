@extends('theme::layouts.app')

@section('content')
@include('theme::account.auth._card', ['title' => __('Yeni şifre')])
    <form method="post" action="{{ route('password.update') }}" class="mt-8 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        @include('theme::partials.field', ['name' => 'email', 'label' => __('E-posta'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'value' => $request->query('email')])
        @include('theme::partials.field', ['name' => 'password', 'label' => __('Yeni şifre'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'])
        @include('theme::partials.field', ['name' => 'password_confirmation', 'label' => __('Yeni şifre (tekrar)'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'])
        <button class="btn btn-primary w-full">{{ __('Şifreyi kaydet') }}</button>
    </form>
</div>
@endsection
