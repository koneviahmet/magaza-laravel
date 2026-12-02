<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/** Sağlayıcıyla her etkileşimin denetim kaydı — yalnızca ekleme; yükler maskelenmiş. */
#[Guarded(['*'])]
class PaymentTransaction extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['request_payload' => 'array', 'response_payload' => 'array', 'created_at' => 'datetime'];
    }
}
