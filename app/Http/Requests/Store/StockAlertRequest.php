<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;

class StockAlertRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['variant_id' => ['required', 'integer'], 'email' => ['required', 'email:rfc', 'max:190']];
    }

    public function attributes(): array
    {
        return ['email' => __('e-posta')];
    }
}
