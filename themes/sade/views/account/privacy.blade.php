@extends('theme::layouts.app')

@section('content')
@include('theme::account._layout', ['active' => 'privacy'])
    <h1 class="font-heading text-3xl font-semibold">{{ __('Gizlilik ve verilerim') }}</h1>

    <section class="mt-8 rounded-card border border-border p-6 text-sm">
        <h2 class="font-semibold">{{ __('Verilerimi indir') }}</h2>
        <p class="mt-2 text-muted">{{ __('Profil, adres, sipariş ve favori bilgileriniz makine tarafından okunabilir (JSON) bir dosya olarak indirilir.') }}</p>
        <a href="{{ route('store.account.privacy.export') }}" class="btn btn-outline mt-4">{{ __('Verilerimi indir') }}</a>
    </section>

    <section class="mt-8 rounded-card border border-danger/40 p-6 text-sm">
        <h2 class="font-semibold text-danger">{{ __('Hesabımı sil') }}</h2>
        @if ($customer->status === \App\Domain\Customer\Enums\CustomerStatus::PendingDeletion)
            <p class="mt-2">{{ __('Silme talebiniz alındı (:date). Bekleme süresi sonunda kişisel verileriniz silinir.', ['date' => $customer->deletion_requested_at?->timezone(config('app.timezone'))->format('d.m.Y')]) }}</p>
            <form method="post" action="{{ route('store.account.privacy.cancel') }}" class="mt-4">@csrf<button class="btn btn-outline">{{ __('Talebi iptal et') }}</button></form>
        @elseif ($blockingOrders > 0)
            <p class="mt-2 text-muted">{{ __('Tamamlanmamış :n siparişiniz var. Siparişler tamamlandıktan sonra hesabınızı silebilirsiniz.', ['n' => $blockingOrders]) }}</p>
        @else
            <p class="mt-2 text-muted">{{ __('Talebinizden :days gün sonra adresleriniz, favorileriniz ve iletişim bilgileriniz silinir; bu sürede giriş yapıp vazgeçebilirsiniz. Yasal saklama yükümlülüğü olan fatura ve sipariş kayıtları, hesabınızla bağı koparılarak saklanır.', ['days' => $graceDays]) }}</p>
            <form method="post" action="{{ route('store.account.privacy.delete') }}" class="mt-4 space-y-3">
                @csrf
                <label class="flex items-start gap-2"><input type="checkbox" name="confirm" value="1" required class="mt-0.5 size-4 accent-[var(--color-danger)]"> {{ __('Hesabımın silinmesini istiyorum.') }}</label>
                @error('confirm')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                <button class="btn border border-danger text-danger">{{ __('Hesabımı sil') }}</button>
            </form>
        @endif
    </section>
@include('theme::account._end')
@endsection
