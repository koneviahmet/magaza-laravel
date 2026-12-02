@extends('theme::layouts.app')

@section('content')
@include('theme::account.auth._card', ['title' => __('Şifrenizi onaylayın'), 'subtitle' => __('Bu bölüm kişisel verilerinizi içerdiği için şifrenizi tekrar girmeniz gerekiyor.')])
    <form method="post" action="{{ route('password.confirm.store') }}" class="mt-8 space-y-4">
        @csrf
        @include('theme::partials.field', ['name' => 'password', 'label' => __('Şifre'), 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password'])
        <button class="btn btn-primary w-full">{{ __('Onayla') }}</button>
    </form>
</div>
@endsection
