<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;

class NewsletterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['email' => ['required', 'email:rfc', 'max:190'], 'consent' => ['accepted']];
    }

    public function attributes(): array
    {
        return ['email' => __('e-posta'), 'consent' => __('ticari ileti izni')];
    }
}
