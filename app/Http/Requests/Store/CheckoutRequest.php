<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Shared\Validation\TurkishIds;
use App\Settings\CheckoutSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Ödeme adımı formu. Fiyat/toplam istemciden alınmaz; yalnızca kimlikler ve iletişim/adres bilgisi. */
class CheckoutRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalize = fn (?string $p): ?string => $p === null || $p === '' ? $p : (TurkishIds::normalizePhone($p) ?? $p);

        $this->merge([
            'phone' => $normalize($this->input('phone')),
            'shipping' => [...(array) $this->input('shipping', []), 'phone' => $normalize($this->input('shipping.phone') ?: $this->input('phone'))],
            'billing' => [...(array) $this->input('billing', []), 'phone' => $normalize($this->input('billing.phone') ?: $this->input('phone'))],
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $identity = resolve(CheckoutSettings::class)->collect_identity_number;
        $separateBilling = $this->boolean('billing_different');
        $billingPrefix = $separateBilling ? 'billing' : 'shipping';
        $corporate = $this->input("{$billingPrefix}.billing_type") === 'corporate';

        $address = fn (string $p, bool $required): array => [
            "{$p}.first_name" => [$required ? 'required' : 'nullable', 'string', 'max:80'],
            "{$p}.last_name" => [$required ? 'required' : 'nullable', 'string', 'max:80'],
            "{$p}.phone" => [$required ? 'required' : 'nullable', 'regex:/^\+90[2-5]\d{9}$/'],
            "{$p}.province_id" => [$required ? 'required' : 'nullable', 'integer', Rule::exists('provinces', 'id')],
            "{$p}.district" => [$required ? 'required' : 'nullable', 'string', 'max:64'],
            "{$p}.neighbourhood" => ['nullable', 'string', 'max:128'],
            "{$p}.address_line" => [$required ? 'required' : 'nullable', 'string', 'min:10', 'max:500'],
            "{$p}.postal_code" => ['nullable', 'regex:/^\d{5}$/'],
        ];

        return [
            'checkout' => ['required', 'string', 'size:26'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => [resolve(CheckoutSettings::class)->require_phone ? 'required' : 'nullable', 'regex:/^\+90[2-5]\d{9}$/'],
            ...$address('shipping', true),
            'billing_different' => ['boolean'],
            ...$address('billing', $separateBilling),
            "{$billingPrefix}.billing_type" => ['required', Rule::in(['individual', 'corporate'])],
            "{$billingPrefix}.identity_number" => [
                ! $corporate && $identity === 'required' ? 'required' : 'nullable',
                fn (string $a, mixed $v, Closure $fail) => $v !== null && $v !== '' && ! TurkishIds::isValidTckn((string) $v) ? $fail(__('Geçerli bir T.C. kimlik numarası girin.')) : null,
            ],
            "{$billingPrefix}.company_name" => [$corporate ? 'required' : 'nullable', 'string', 'max:200'],
            "{$billingPrefix}.tax_number" => [
                $corporate ? 'required' : 'nullable',
                fn (string $a, mixed $v, Closure $fail) => $v !== null && $v !== '' && ! TurkishIds::isValidVkn((string) $v) && ! TurkishIds::isValidTckn((string) $v) ? $fail(__('Geçerli bir vergi kimlik numarası girin.')) : null,
            ],
            "{$billingPrefix}.tax_office" => [$corporate ? 'required' : 'nullable', 'string', 'max:100'],
            'shipping_method_id' => ['required', 'integer', Rule::exists('shipping_methods', 'id')->where('is_active', true)],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'gift_wrap' => ['boolean'],
            'gift_message' => ['nullable', 'string', 'max:300'],
            'customer_note' => ['nullable', 'string', 'max:500'],
            'save_address' => ['boolean'],
            'quote' => ['required', 'string', 'size:64'],
            'accept_preliminary' => ['accepted'],
            'accept_distance_sales' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'email' => 'e-posta', 'phone' => 'telefon',
            'shipping.first_name' => 'ad', 'shipping.last_name' => 'soyad', 'shipping.province_id' => 'il', 'shipping.district' => 'ilçe',
            'shipping.address_line' => 'adres', 'shipping.postal_code' => 'posta kodu', 'shipping.phone' => 'telefon',
            'billing.first_name' => 'fatura adı', 'billing.last_name' => 'fatura soyadı', 'billing.province_id' => 'fatura ili',
            'billing.district' => 'fatura ilçesi', 'billing.address_line' => 'fatura adresi',
            'shipping.company_name' => 'firma adı', 'billing.company_name' => 'firma adı',
            'shipping.tax_number' => 'vergi numarası', 'billing.tax_number' => 'vergi numarası',
            'shipping.tax_office' => 'vergi dairesi', 'billing.tax_office' => 'vergi dairesi',
            'shipping_method_id' => 'kargo yöntemi',
            'payment_method' => 'ödeme yöntemi',
            'accept_preliminary' => 'ön bilgilendirme formu', 'accept_distance_sales' => 'mesafeli satış sözleşmesi',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Telefon numarasını 05xx xxx xx xx biçiminde girin.',
            'shipping.phone.regex' => 'Telefon numarasını 05xx xxx xx xx biçiminde girin.',
            'accept_preliminary.accepted' => 'Ön bilgilendirme formunu onaylamanız gerekiyor.',
            'accept_distance_sales.accepted' => 'Mesafeli satış sözleşmesini onaylamanız gerekiyor.',
        ];
    }
}
