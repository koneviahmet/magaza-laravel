@extends('theme::layouts.app')

@section('content')
@php($sh = 'shipping')
<div class="mx-auto max-w-6xl px-4 py-10 sm:px-6"
     x-data="checkout(@js([
        'quoteUrl' => route('store.checkout.quote'),
        'agreementUrl' => route('store.checkout.agreement', '__TYPE__'),
        'quote' => $totals->quoteHash(),
        'shippingMethodId' => $selectedShipping,
        'paymentMethod' => $selectedPayment,
        'payments' => $paymentMethods,
        'giftWrap' => (bool) old('gift_wrap'),
        'billingDifferent' => (bool) old('billing_different'),
        'billingType' => old(old('billing_different') ? 'billing.billing_type' : 'shipping.billing_type', 'individual'),
        'totals' => [
            'subtotal' => $totals->subtotal->format(),
            'discounts' => $totals->discountRows(),
            'shipping' => $selectedShipping ? ($totals->shippingTotal->isZero() ? __('Ücretsiz') : $totals->shippingTotal->format()) : '—',
            'gift_wrap' => $totals->giftWrapTotal->isZero() ? null : $totals->giftWrapTotal->format(),
            'payment_fee' => $totals->paymentFeeTotal->isZero() ? null : $totals->paymentFeeTotal->format(),
            'vat' => $totals->vatTotal->format(),
            'total' => $totals->grandTotal->format(),
        ],
        'options' => array_map(fn ($o) => ['id' => $o->method->id, 'name' => $o->method->getTranslation('name', app()->getLocale()), 'price' => $o->isFree ? __('Ücretsiz') : $o->amount->format(), 'estimate' => $o->method->estimateLabel()], $shippingOptions),
     ]))">
    <h1 class="font-heading text-3xl font-semibold tracking-tight">{{ __('Ödeme') }}</h1>
    <div class="mt-6">@include('theme::partials.flash')</div>

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-card border border-danger bg-surface px-4 py-3 text-sm text-danger">
            {{ __('Lütfen işaretli alanları kontrol edin.') }}
        </div>
    @endif

    <form method="post" action="{{ route('store.checkout.place') }}" x-ref="form" @submit="submitting = true" class="grid gap-10 lg:grid-cols-[1fr_22rem]" novalidate>
        @csrf
        <input type="hidden" name="checkout" value="{{ $checkoutId }}">
        <input type="hidden" name="quote" :value="quote">

        <div class="space-y-10">
            {{-- İletişim --}}
            <section>
                <h2 class="text-lg font-semibold">1. {{ __('İletişim') }}</h2>
                @unless ($canSaveAddress ?? false)
                    <p class="mt-1 text-sm text-muted">{{ __('Üye misiniz?') }} <a href="{{ route('login') }}" class="underline">{{ __('Giriş yapın') }}</a> — {{ __('adresiniz otomatik dolsun.') }}</p>
                @endunless
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @include('theme::partials.field', ['name' => 'email', 'label' => __('E-posta'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email'])
                    @include('theme::partials.field', ['name' => 'phone', 'label' => __('Cep telefonu'), 'type' => 'tel', 'required' => $settings->require_phone, 'autocomplete' => 'tel', 'inputmode' => 'tel'])
                </div>
            </section>

            {{-- Teslimat adresi --}}
            <section>
                <h2 class="text-lg font-semibold">2. {{ __('Teslimat adresi') }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @include('theme::partials.field', ['name' => 'shipping.first_name', 'label' => __('Ad'), 'required' => true, 'autocomplete' => 'given-name', 'maxlength' => 80])
                    @include('theme::partials.field', ['name' => 'shipping.last_name', 'label' => __('Soyad'), 'required' => true, 'autocomplete' => 'family-name', 'maxlength' => 80])
                    <div>
                        <label for="shipping-province_id" class="block text-sm font-medium">{{ __('İl') }} <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="shipping-province_id" name="shipping[province_id]" required x-model="provinceId" @change="refresh()"
                            class="mt-1 w-full rounded-button border bg-background px-3 py-2 @error('shipping.province_id') border-danger @else border-border @enderror">
                            <option value="">{{ __('Seçin') }}</option>
                            @foreach ($provinces as $id => $name)
                                <option value="{{ $id }}" @selected((int) old('shipping.province_id') === $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('shipping.province_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                    </div>
                    @include('theme::partials.field', ['name' => 'shipping.district', 'label' => __('İlçe'), 'required' => true, 'autocomplete' => 'address-level2', 'maxlength' => 64])
                    @include('theme::partials.field', ['name' => 'shipping.neighbourhood', 'label' => __('Mahalle'), 'maxlength' => 128])
                    @include('theme::partials.field', ['name' => 'shipping.postal_code', 'label' => __('Posta kodu'), 'inputmode' => 'numeric', 'maxlength' => 5, 'autocomplete' => 'postal-code'])
                    @include('theme::partials.field', ['name' => 'shipping.address_line', 'label' => __('Adres (sokak, bina, daire)'), 'required' => true, 'autocomplete' => 'street-address', 'maxlength' => 500, 'class' => 'sm:col-span-2'])
                </div>
                @if ($canSaveAddress ?? false)
                    <label class="mt-3 flex items-center gap-2 text-sm">
                        <input type="checkbox" name="save_address" value="1" @checked(old('save_address', true)) class="size-4 accent-[var(--color-primary)]"> {{ __('Bu adresi adres defterime kaydet') }}
                    </label>
                @endif
            </section>

            {{-- Fatura --}}
            <section>
                <h2 class="text-lg font-semibold">3. {{ __('Fatura bilgileri') }}</h2>
                <label class="mt-4 flex items-center gap-2 text-sm">
                    <input type="checkbox" name="billing_different" value="1" x-model="billingDifferent" class="size-4 accent-[var(--color-primary)]">
                    {{ __('Fatura adresim teslimat adresinden farklı') }}
                </label>

                <template x-if="billingDifferent">
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @include('theme::partials.field', ['name' => 'billing.first_name', 'label' => __('Ad'), 'required' => true, 'maxlength' => 80])
                        @include('theme::partials.field', ['name' => 'billing.last_name', 'label' => __('Soyad'), 'required' => true, 'maxlength' => 80])
                        <div>
                            <label for="billing-province_id" class="block text-sm font-medium">{{ __('İl') }}</label>
                            <select id="billing-province_id" name="billing[province_id]" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                                <option value="">{{ __('Seçin') }}</option>
                                @foreach ($provinces as $id => $name)<option value="{{ $id }}" @selected((int) old('billing.province_id') === $id)>{{ $name }}</option>@endforeach
                            </select>
                            @error('billing.province_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                        @include('theme::partials.field', ['name' => 'billing.district', 'label' => __('İlçe'), 'required' => true, 'maxlength' => 64])
                        @include('theme::partials.field', ['name' => 'billing.address_line', 'label' => __('Adres'), 'required' => true, 'maxlength' => 500, 'class' => 'sm:col-span-2'])
                    </div>
                </template>

                @php($bp = old('billing_different') ? 'billing' : 'shipping')
                <fieldset class="mt-4">
                    <legend class="sr-only">{{ __('Fatura türü') }}</legend>
                    <div class="flex gap-4 text-sm">
                        <label class="flex items-center gap-2"><input type="radio" :name="(billingDifferent ? 'billing' : 'shipping') + '[billing_type]'" value="individual" x-model="billingType" class="accent-[var(--color-primary)]"> {{ __('Bireysel') }}</label>
                        <label class="flex items-center gap-2"><input type="radio" :name="(billingDifferent ? 'billing' : 'shipping') + '[billing_type]'" value="corporate" x-model="billingType" class="accent-[var(--color-primary)]"> {{ __('Kurumsal') }}</label>
                    </div>
                </fieldset>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <template x-if="billingType === 'individual' && {{ $settings->collect_identity_number === 'off' ? 'false' : 'true' }}">
                        <div>
                            <label for="identity" class="block text-sm font-medium">{{ __('T.C. kimlik no') }} @if ($settings->collect_identity_number === 'optional')<span class="text-muted">({{ __('isteğe bağlı') }})</span>@endif</label>
                            <input id="identity" :name="(billingDifferent ? 'billing' : 'shipping') + '[identity_number]'" value="{{ old($bp.'.identity_number') }}" inputmode="numeric" maxlength="11" autocomplete="off" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                            @error($bp.'.identity_number')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>
                    </template>
                    <template x-if="billingType === 'corporate'">
                        <div class="contents">
                            <div class="sm:col-span-2">
                                <label for="company" class="block text-sm font-medium">{{ __('Firma unvanı') }} <span class="text-danger">*</span></label>
                                <input id="company" :name="(billingDifferent ? 'billing' : 'shipping') + '[company_name]'" value="{{ old($bp.'.company_name') }}" maxlength="200" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                                @error($bp.'.company_name')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="tax_number" class="block text-sm font-medium">{{ __('Vergi numarası') }} <span class="text-danger">*</span></label>
                                <input id="tax_number" :name="(billingDifferent ? 'billing' : 'shipping') + '[tax_number]'" value="{{ old($bp.'.tax_number') }}" inputmode="numeric" maxlength="11" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                                @error($bp.'.tax_number')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="tax_office" class="block text-sm font-medium">{{ __('Vergi dairesi') }} <span class="text-danger">*</span></label>
                                <input id="tax_office" :name="(billingDifferent ? 'billing' : 'shipping') + '[tax_office]'" value="{{ old($bp.'.tax_office') }}" maxlength="100" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">
                                @error($bp.'.tax_office')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </template>
                </div>
            </section>

            {{-- Kargo --}}
            <section>
                <h2 class="text-lg font-semibold">4. {{ __('Kargo') }}</h2>
                <div class="mt-4 space-y-2" role="radiogroup" aria-label="{{ __('Kargo yöntemi') }}">
                    <template x-for="option in options" :key="option.id">
                        <label class="flex cursor-pointer items-center gap-3 rounded-card border border-border p-4 has-[:checked]:border-foreground">
                            <input type="radio" name="shipping_method_id" :value="option.id" x-model.number="shippingMethodId" @change="refresh()" class="accent-[var(--color-primary)]">
                            <span class="flex-1"><span class="block font-medium" x-text="option.name"></span><span class="text-sm text-muted" x-text="option.estimate"></span></span>
                            <span class="font-semibold" x-text="option.price"></span>
                        </label>
                    </template>
                    <p x-show="options.length === 0" class="text-sm text-danger">{{ __('Bu il için kargo seçeneği bulunamadı.') }}</p>
                    @error('shipping_method_id')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                </div>
            </section>

            {{-- Ödeme --}}
            <section>
                <h2 class="text-lg font-semibold">5. {{ __('Ödeme yöntemi') }}</h2>
                <div class="mt-4 space-y-2" role="radiogroup" aria-label="{{ __('Ödeme yöntemi') }}">
                    <template x-for="option in payments" :key="option.value">
                        <label class="flex cursor-pointer items-center gap-3 rounded-card border border-border p-4 has-[:checked]:border-foreground">
                            <input type="radio" name="payment_method" :value="option.value" x-model="paymentMethod" @change="refresh()" class="accent-[var(--color-primary)]">
                            <span class="flex-1"><span class="block font-medium" x-text="option.label"></span><span class="text-sm text-muted" x-text="option.hint"></span></span>
                            <span class="text-sm font-semibold" x-text="option.fee"></span>
                        </label>
                    </template>
                    <p x-show="payments.length === 0" class="text-sm text-danger">{{ __('Şu anda kullanılabilir ödeme yöntemi yok.') }}</p>
                    @error('payment_method')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                </div>
            </section>

            {{-- Ek --}}
            <section class="space-y-4">
                <h2 class="text-lg font-semibold">6. {{ __('Ek seçenekler') }}</h2>
                @if ($settings->gift_wrap_enabled)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="gift_wrap" value="1" x-model="giftWrap" @change="refresh()" class="size-4 accent-[var(--color-primary)]">
                        {{ __('Hediye paketi') }} (+{{ \App\Domain\Shared\ValueObjects\Money::of($settings->gift_wrap_fee, store()->currency())->format() }})
                    </label>
                    <div x-show="giftWrap" x-cloak>
                        <label for="gift_message" class="block text-sm font-medium">{{ __('Hediye notu') }}</label>
                        <textarea id="gift_message" name="gift_message" maxlength="300" rows="2" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">{{ old('gift_message') }}</textarea>
                    </div>
                @endif
                @if ($settings->order_note_enabled)
                    <div>
                        <label for="customer_note" class="block text-sm font-medium">{{ __('Sipariş notu') }} <span class="text-muted">({{ __('isteğe bağlı') }})</span></label>
                        <textarea id="customer_note" name="customer_note" maxlength="500" rows="2" class="mt-1 w-full rounded-button border border-border bg-background px-3 py-2">{{ old('customer_note') }}</textarea>
                    </div>
                @endif
            </section>
        </div>

        {{-- Özet --}}
        <aside class="h-fit space-y-5 rounded-card bg-surface p-6 lg:sticky lg:top-24">
            @hook('checkout.before_summary')
            <h2 class="font-semibold">{{ __('Sipariş özeti') }}</h2>
            <ul class="space-y-3 text-sm">
                @foreach ($totals->lines as $line)
                    <li class="flex justify-between gap-3">
                        <span>{{ $line->variant->product?->getTranslation('name', app()->getLocale()) }}@if ($line->variant->optionValues->isNotEmpty())<span class="text-muted"> · {{ $line->variant->optionLabel() }}</span>@endif <span class="text-muted">×{{ $line->quantity }}</span></span>
                        <span class="shrink-0">{{ $line->lineTotal->format() }}</span>
                    </li>
                @endforeach
            </ul>
            <dl class="space-y-2 border-t border-border pt-4 text-sm" aria-live="polite">
                <div class="flex justify-between"><dt>{{ __('Ara toplam') }}</dt><dd x-text="totals.subtotal"></dd></div>
                <template x-for="d in totals.discounts" :key="d.label">
                    <div class="flex justify-between text-success"><dt x-text="d.label"></dt><dd x-text="d.amount"></dd></div>
                </template>
                <div class="flex justify-between"><dt>{{ __('Kargo') }}</dt><dd x-text="totals.shipping"></dd></div>
                <div class="flex justify-between" x-show="totals.gift_wrap"><dt>{{ __('Hediye paketi') }}</dt><dd x-text="totals.gift_wrap"></dd></div>
                <div class="flex justify-between" x-show="totals.payment_fee"><dt>{{ __('Kapıda ödeme ücreti') }}</dt><dd x-text="totals.payment_fee"></dd></div>
                <div class="flex justify-between border-t border-border pt-3 text-base font-semibold"><dt>{{ __('Toplam') }}</dt><dd x-text="totals.total"></dd></div>
                <div class="flex justify-between text-xs text-muted"><dt>{{ __('Dahil KDV') }}</dt><dd x-text="totals.vat"></dd></div>
            </dl>

            <div class="space-y-3 text-sm">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="accept_preliminary" value="1" @checked(old('accept_preliminary')) class="mt-0.5 size-4 accent-[var(--color-primary)]">
                    <span><button type="button" class="underline" @click="openAgreement('preliminary_information')">{{ __('Ön bilgilendirme formunu') }}</button> {{ __('okudum, onaylıyorum.') }}</span>
                </label>
                @error('accept_preliminary')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="accept_distance_sales" value="1" @checked(old('accept_distance_sales')) class="mt-0.5 size-4 accent-[var(--color-primary)]">
                    <span><button type="button" class="underline" @click="openAgreement('distance_sales')">{{ __('Mesafeli satış sözleşmesini') }}</button> {{ __('okudum, onaylıyorum.') }}</span>
                </label>
                @error('accept_distance_sales')<p class="text-xs text-danger">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="btn btn-primary w-full" :disabled="submitting || loading || options.length === 0 || ! paymentMethod">
                <span x-show="! submitting">{{ __('Siparişi tamamla') }}</span>
                <span x-show="submitting" x-cloak>{{ __('İşleniyor…') }}</span>
            </button>
            <p class="text-xs text-muted" x-show="paymentMethod === 'card'">{{ __('Siparişi tamamlayınca güvenli ödeme sayfasına yönlendirileceksiniz. Kart bilgileriniz mağazamızda saklanmaz.') }}</p>
        </aside>

        <dialog x-ref="dialog" class="m-auto max-h-[85vh] w-[min(48rem,92vw)] overflow-y-auto rounded-card bg-background p-6 text-foreground backdrop:bg-black/50">
            <div class="flex items-start justify-between gap-4">
                <h2 class="font-heading text-xl font-semibold" x-text="agreementTitle"></h2>
                <button type="button" class="p-1" @click="$refs.dialog.close()" aria-label="{{ __('Kapat') }}">✕</button>
            </div>
            <div class="mt-4" x-html="agreementHtml"></div>
        </dialog>
    </form>
</div>

<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    function checkout(cfg) {
        return {
            ...cfg,
            provinceId: '{{ old('shipping.province_id') }}',
            submitting: false,
            loading: false,
            agreementTitle: '',
            agreementHtml: '',
            async refresh() {
                this.loading = true;
                try {
                    const body = new FormData();
                    body.append('_token', document.querySelector('input[name=_token]').value);
                    body.append('province_id', this.provinceId || '');
                    body.append('shipping_method_id', this.shippingMethodId || '');
                    body.append('gift_wrap', this.giftWrap ? 1 : 0);
                    body.append('payment_method', this.paymentMethod || '');
                    const res = await fetch(this.quoteUrl, { method: 'POST', body, headers: { Accept: 'application/json' } });
                    if (! res.ok) return;
                    const data = await res.json();
                    this.options = data.shipping_options;
                    this.shippingMethodId = data.shipping_method_id;
                    this.totals = data;
                    this.quote = data.quote;
                    this.payments = data.payment_methods;
                    this.paymentMethod = data.payment_method;
                } finally {
                    this.loading = false;
                }
            },
            async openAgreement(type) {
                const body = new FormData(this.$refs.form);
                const res = await fetch(this.agreementUrl.replace('__TYPE__', type), { method: 'POST', body });
                this.agreementHtml = await res.text();
                this.agreementTitle = type === 'distance_sales' ? '{{ __('Mesafeli Satış Sözleşmesi') }}' : '{{ __('Ön Bilgilendirme Formu') }}';
                this.$refs.dialog.showModal();
            },
        };
    }
</script>
@endsection
