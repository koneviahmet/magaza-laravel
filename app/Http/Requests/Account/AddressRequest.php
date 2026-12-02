<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use App\Domain\Shared\Validation\TurkishIds;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adres defteri formu — ödeme adımındaki adres kurallarıyla aynı. */
class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('customer')->check();
    }

    protected function prepareForValidation(): void
    {
        $phone = (string) $this->input('phone', '');
        $this->merge(['phone' => $phone === '' ? $phone : (TurkishIds::normalizePhone($phone) ?? $phone)]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $corporate = $this->input('billing_type') === 'corporate';

        return [
            'label' => ['nullable', 'string', 'max:40'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'regex:/^\+90[2-5]\d{9}$/'],
            'province_id' => ['required', 'integer', Rule::exists('provinces', 'id')],
            'district' => ['required', 'string', 'max:64'],
            'neighbourhood' => ['nullable', 'string', 'max:128'],
            'address_line' => ['required', 'string', 'min:10', 'max:500'],
            'postal_code' => ['nullable', 'regex:/^\d{5}$/'],
            'billing_type' => ['required', Rule::in(['individual', 'corporate'])],
            'identity_number' => ['nullable', fn (string $a, mixed $v, Closure $fail) => $v !== null && $v !== '' && ! TurkishIds::isValidTckn((string) $v) ? $fail(__('Geçerli bir T.C. kimlik numarası girin.')) : null],
            'company_name' => [$corporate ? 'required' : 'nullable', 'string', 'max:200'],
            'tax_office' => [$corporate ? 'required' : 'nullable', 'string', 'max:100'],
            'tax_number' => [$corporate ? 'required' : 'nullable', fn (string $a, mixed $v, Closure $fail) => $v !== null && $v !== '' && ! TurkishIds::isValidVkn((string) $v) && ! TurkishIds::isValidTckn((string) $v) ? $fail(__('Geçerli bir vergi kimlik numarası girin.')) : null],
            'is_default' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'label' => 'adres adı', 'first_name' => 'ad', 'last_name' => 'soyad', 'phone' => 'telefon', 'province_id' => 'il',
            'district' => 'ilçe', 'neighbourhood' => 'mahalle', 'address_line' => 'adres', 'postal_code' => 'posta kodu',
            'company_name' => 'firma adı', 'tax_office' => 'vergi dairesi', 'tax_number' => 'vergi numarası',
        ];
    }
}
