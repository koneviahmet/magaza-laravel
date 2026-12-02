<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Domain\Legal\Models\DataSubjectRequest;
use App\Domain\Shared\Validation\TurkishIds;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DataSubjectRequestForm extends FormRequest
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
            'request_type' => ['required', Rule::in(array_keys(DataSubjectRequest::TYPES))],
            'details' => ['required', 'string', 'min:10', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => __('ad soyad'), 'email' => __('e-posta'), 'phone' => __('telefon'), 'request_type' => __('talep türü'), 'details' => __('açıklama')];
    }
}
