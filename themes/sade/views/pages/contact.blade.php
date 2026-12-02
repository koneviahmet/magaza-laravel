@extends('theme::layouts.app')

@section('content')
<div class="mx-auto grid max-w-5xl gap-12 px-4 py-12 sm:px-6 md:grid-cols-[1fr_1.4fr]">
    <div>
        <h1 class="font-heading text-4xl font-semibold tracking-tight">{{ $page ? $page->getTranslation('title', app()->getLocale()) : __('İletişim') }}</h1>
        @if ($page?->getTranslation('body', app()->getLocale()))
            <div class="prose-store mt-6">{!! $page->getTranslation('body', app()->getLocale()) !!}</div>
        @endif
        <dl class="mt-8 space-y-3 text-sm">
            @if ($general->phone)<div><dt class="text-muted">{{ __('Telefon') }}</dt><dd><a href="tel:{{ preg_replace('/\s+/', '', $general->phone) }}" class="hover:underline">{{ $general->phone }}</a></dd></div>@endif
            @if ($general->email)<div><dt class="text-muted">{{ __('E-posta') }}</dt><dd><a href="mailto:{{ $general->email }}" class="hover:underline">{{ $general->email }}</a></dd></div>@endif
            @if ($general->address)<div><dt class="text-muted">{{ __('Adres') }}</dt><dd>{{ $general->address }}</dd></div>@endif
        </dl>
    </div>

    @if ($enabled)
        <div class="rounded-card border border-border p-6">
            @if (session('contact_ok'))
                <div role="status" class="rounded-card border border-success bg-surface px-4 py-3 text-sm text-success">{{ session('contact_ok') }}</div>
            @else
                <form method="post" action="{{ route('store.contact.submit') }}" class="grid gap-4 sm:grid-cols-2">
                    @csrf
                    {{-- Tuzak alanı: insanlar görmez, botlar doldurur. --}}
                    <div class="hidden" aria-hidden="true"><label>Web sitesi <input name="website" tabindex="-1" autocomplete="off"></label></div>
                    @include('theme::partials.field', ['name' => 'name', 'label' => __('Ad soyad'), 'required' => true, 'autocomplete' => 'name', 'maxlength' => 120])
                    @include('theme::partials.field', ['name' => 'email', 'label' => __('E-posta'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email'])
                    @include('theme::partials.field', ['name' => 'phone', 'label' => __('Telefon (isteğe bağlı)'), 'type' => 'tel', 'autocomplete' => 'tel'])
                    @include('theme::partials.field', ['name' => 'order_number', 'label' => __('Sipariş no (varsa)'), 'maxlength' => 32])
                    @include('theme::partials.field', ['name' => 'subject', 'label' => __('Konu'), 'required' => true, 'maxlength' => 160, 'class' => 'sm:col-span-2'])
                    <div class="sm:col-span-2">
                        <label for="message" class="block text-sm font-medium">{{ __('Mesajınız') }} <span class="text-danger" aria-hidden="true">*</span></label>
                        <textarea id="message" name="message" rows="6" required maxlength="5000" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">{{ old('message') }}</textarea>
                        @error('message')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                    </div>
                    <label class="flex items-start gap-2 text-sm sm:col-span-2">
                        <input type="checkbox" name="accept_privacy" value="1" required class="mt-0.5 size-4 accent-[var(--color-primary)]">
                        <span class="text-muted">{{ __('Mesajıma yanıt verilmesi amacıyla bilgilerimin işlenmesine ilişkin aydınlatma metnini okudum.') }}</span>
                    </label>
                    @error('accept_privacy')<p class="text-xs text-danger sm:col-span-2">{{ $message }}</p>@enderror
                    <div class="sm:col-span-2">@include('theme::partials.turnstile')</div>
                    <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('Gönder') }}</button></div>
                </form>
            @endif
        </div>
    @endif
</div>
@endsection
