<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;

class OrderLookupRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'number' => mb_strtoupper(trim((string) $this->input('number'))),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'number' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9-]+$/'],
            'email' => ['required', 'email', 'max:190'],
        ];
    }
}
