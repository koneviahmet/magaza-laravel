@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'addresses'])
    @php($a = $address)
    <h1 class="font-heading text-3xl font-semibold">{{ $a ? __('Adresi düzenle') : __('Yeni adres') }}</h1>
    <form method="post" action="{{ $a ? route('store.account.addresses.update', $a->id) : route('store.account.addresses.store') }}" class="mt-8 grid gap-4 sm:grid-cols-2"
          x-data="{ billingType: @js(old('billing_type', $a?->billing_type ?? 'individual')) }">
        @csrf @if ($a) @method('PUT') @endif
        @include('theme::partials.field', ['name' => 'label', 'label' => __('Adres adı (Ev, İş…)'), 'maxlength' => 40, 'value' => $a?->label, 'class' => 'sm:col-span-2'])
        @include('theme::partials.field', ['name' => 'first_name', 'label' => __('Ad'), 'required' => true, 'maxlength' => 80, 'value' => $a?->first_name])
        @include('theme::partials.field', ['name' => 'last_name', 'label' => __('Soyad'), 'required' => true, 'maxlength' => 80, 'value' => $a?->last_name])
        @include('theme::partials.field', ['name' => 'phone', 'label' => __('Cep telefonu'), 'type' => 'tel', 'required' => true, 'value' => $a?->phone])
        <div>
            <label for="province_id" class="block text-sm font-medium">{{ __('İl') }} <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="province_id" name="province_id" required class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                <option value="">{{ __('Seçin') }}</option>
                @foreach ($provinces as $id => $name)<option value="{{ $id }}" @selected((int) old('province_id', $a?->province_id) === $id)>{{ $name }}</option>@endforeach
            </select>
            @error('province_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
        </div>
        @include('theme::partials.field', ['name' => 'district', 'label' => __('İlçe'), 'required' => true, 'maxlength' => 64, 'value' => $a?->district])
        @include('theme::partials.field', ['name' => 'neighbourhood', 'label' => __('Mahalle'), 'maxlength' => 128, 'value' => $a?->neighbourhood])
        @include('theme::partials.field', ['name' => 'postal_code', 'label' => __('Posta kodu'), 'maxlength' => 5, 'value' => $a?->postal_code])
        @include('theme::partials.field', ['name' => 'address_line', 'label' => __('Adres (sokak, bina, daire)'), 'required' => true, 'maxlength' => 500, 'value' => $a?->address_line, 'class' => 'sm:col-span-2'])

        <fieldset class="sm:col-span-2">
            <legend class="text-sm font-medium">{{ __('Fatura türü') }}</legend>
            <div class="mt-2 flex gap-6 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="billing_type" value="individual" x-model="billingType" class="accent-[var(--color-primary)]"> {{ __('Bireysel') }}</label>
                <label class="flex items-center gap-2"><input type="radio" name="billing_type" value="corporate" x-model="billingType" class="accent-[var(--color-primary)]"> {{ __('Kurumsal') }}</label>
            </div>
        </fieldset>
        <div x-show="billingType === 'individual'" class="sm:col-span-2">
            @include('theme::partials.field', ['name' => 'identity_number', 'label' => __('T.C. kimlik no (isteğe bağlı)'), 'maxlength' => 11, 'value' => $a?->identity_number])
        </div>
        <div x-show="billingType === 'corporate'" x-cloak class="grid gap-4 sm:col-span-2 sm:grid-cols-3">
            @include('theme::partials.field', ['name' => 'company_name', 'label' => __('Firma adı'), 'maxlength' => 200, 'value' => $a?->company_name])
            @include('theme::partials.field', ['name' => 'tax_office', 'label' => __('Vergi dairesi'), 'maxlength' => 100, 'value' => $a?->tax_office])
            @include('theme::partials.field', ['name' => 'tax_number', 'label' => __('Vergi no'), 'maxlength' => 11, 'value' => $a?->tax_number])
        </div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2">
            <input type="hidden" name="is_default" value="0">
            <input type="checkbox" name="is_default" value="1" @checked(old('is_default', $a?->is_default)) class="size-4 accent-[var(--color-primary)]"> {{ __('Varsayılan adresim olsun') }}
        </label>
        <div class="flex gap-3 sm:col-span-2">
            <button class="btn btn-primary">{{ __('Kaydet') }}</button>
            <a href="{{ route('store.account.addresses') }}" class="btn btn-outline">{{ __('Vazgeç') }}</a>
        </div>
    </form>
@include('theme::account._end')
@endsection
