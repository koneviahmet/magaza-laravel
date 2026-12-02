@extends('theme::layouts.app')

@section('content')
<div class="mx-auto max-w-2xl px-4 py-12 sm:px-6">
    <h1 class="font-heading text-4xl font-semibold tracking-tight">{{ __('KVKK başvuru formu') }}</h1>
    <p class="mt-3 text-sm text-muted">{{ __('6698 sayılı Kanun kapsamındaki haklarınızla ilgili başvurunuzu bu formla iletebilirsiniz. Başvurunuz yasal süre içinde yanıtlanır.') }}</p>
    @if ($legal->kvkk_contact_email)
        <p class="mt-2 text-sm text-muted">{{ __('E-posta ile başvuru: ') }}<a href="mailto:{{ $legal->kvkk_contact_email }}" class="underline">{{ $legal->kvkk_contact_email }}</a></p>
    @endif

    @if (session('dsr_ok'))
        <div role="status" class="mt-8 rounded-card border border-success bg-surface px-4 py-3 text-sm text-success">{{ session('dsr_ok') }}</div>
    @else
        <form method="post" action="{{ route('store.dsr.submit') }}" class="mt-8 grid gap-4 sm:grid-cols-2">
            @csrf
            <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
            @include('theme::partials.field', ['name' => 'name', 'label' => __('Ad soyad'), 'required' => true, 'autocomplete' => 'name', 'maxlength' => 120])
            @include('theme::partials.field', ['name' => 'email', 'label' => __('E-posta'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email'])
            @include('theme::partials.field', ['name' => 'phone', 'label' => __('Telefon (isteğe bağlı)'), 'type' => 'tel', 'autocomplete' => 'tel'])
            <div>
                <label for="request_type" class="block text-sm font-medium">{{ __('Talep türü') }} <span class="text-danger" aria-hidden="true">*</span></label>
                <select id="request_type" name="request_type" required class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                    @foreach ($types as $value => $label)<option value="{{ $value }}" @selected(old('request_type') === $value)>{{ __($label) }}</option>@endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label for="details" class="block text-sm font-medium">{{ __('Talebinizin açıklaması') }} <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea id="details" name="details" rows="6" required maxlength="5000" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">{{ old('details') }}</textarea>
                @error('details')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">@include('theme::partials.turnstile')</div>
            <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('Başvuruyu gönder') }}</button></div>
        </form>
    @endif
</div>
@endsection
