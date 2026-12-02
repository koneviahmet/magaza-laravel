@extends('theme::layouts.app')

@section('content')
@include('theme::account.auth._card', ['title' => __('Üye ol')])
    <form method="post" action="{{ route('register.store') }}" class="mt-8 space-y-4">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            @include('theme::partials.field', ['name' => 'first_name', 'label' => __('Ad'), 'required' => true, 'autocomplete' => 'given-name', 'maxlength' => 80])
            @include('theme::partials.field', ['name' => 'last_name', 'label' => __('Soyad'), 'required' => true, 'autocomplete' => 'family-name', 'maxlength' => 80])
        </div>
        @include('theme::partials.field', ['name' => 'email', 'label' => __('E-posta'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email'])
        @include('theme::partials.field', ['name' => 'password', 'label' => __('Şifre'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'])
        @include('theme::partials.field', ['name' => 'password_confirmation', 'label' => __('Şifre (tekrar)'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'])
        <p class="text-xs text-muted">{{ __('En az 10 karakter; harf, büyük-küçük harf ve rakam içermeli.') }}</p>

        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="accept_privacy" value="1" @checked(old('accept_privacy')) required class="mt-0.5 size-4 accent-[var(--color-primary)]">
            <span>
                @if (\App\Domain\Legal\Actions\LegalDocumentActions::current(\App\Domain\Legal\Enums\LegalDocumentType::PrivacyNotice))
                    <a href="{{ route('store.legal', 'kvkk-aydinlatma-metni') }}" target="_blank" class="underline">{{ __('Kişisel verilerin işlenmesine ilişkin aydınlatma metnini') }}</a> {{ __('okudum.') }}
                @else
                    {{ __('Kişisel verilerimin işlenmesine ilişkin aydınlatma metnini okudum.') }}
                @endif
            </span>
        </label>
        @error('accept_privacy')<p class="text-xs text-danger">{{ $message }}</p>@enderror
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="marketing" value="1" @checked(old('marketing')) class="mt-0.5 size-4 accent-[var(--color-primary)]">
            <span class="text-muted">{{ __('Kampanya ve yeniliklerden e-posta ile haberdar olmak için ticari elektronik ileti almayı kabul ediyorum. (İsteğe bağlı)') }}
                @if (\App\Domain\Legal\Actions\LegalDocumentActions::current(\App\Domain\Legal\Enums\LegalDocumentType::CommercialMessageConsent))
                    <a href="{{ route('store.legal', 'ticari-ileti-onay-metni') }}" target="_blank" class="underline">{{ __('Onay metni') }}</a>
                @endif
            </span>
        </label>
@include('theme::partials.turnstile')
        <button class="btn btn-primary w-full">{{ __('Üye ol') }}</button>
    </form>
    <p class="mt-8 text-center text-sm text-muted">{{ __('Zaten üye misiniz?') }} <a href="{{ route('login') }}" class="font-medium text-foreground underline">{{ __('Giriş yapın') }}</a></p>
</div>
@endsection
