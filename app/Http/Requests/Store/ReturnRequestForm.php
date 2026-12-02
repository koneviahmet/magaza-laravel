<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Domain\Order\Enums\ReturnReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnRequestForm extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:100'],
            'items.*' => ['integer', 'min:0', 'max:1000'],
            'reason' => ['required', Rule::enum(ReturnReason::class)],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['items' => __('ürünler'), 'reason' => __('iade sebebi'), 'note' => __('açıklama')];
    }
}
