<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Domain\Shared\Validation\TurkishIds;
use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = trim((string) $this->input('phone', ''));
        $this->merge(['phone' => $phone === '' ? null : (TurkishIds::normalizePhone($phone) ?? $phone)]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'regex:/^\+90[2-5]\d{9}$/'],
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'order_number' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9-]+$/'],
            'accept_privacy' => ['accepted'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => __('ad soyad'), 'email' => __('e-posta'), 'phone' => __('telefon'), 'subject' => __('konu'),
            'message' => __('mesaj'), 'order_number' => __('sipariş numarası'), 'accept_privacy' => __('aydınlatma metni')];
    }
}
