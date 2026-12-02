<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/** Gelen bildirim kutusu: (gateway, idempotency_key) benzersiz — aynı bildirim iki kez işlenmez. */
#[Guarded(['*'])]
class PaymentCallback extends Model
{
    protected function casts(): array
    {
        return ['payload' => 'encrypted', 'signature_valid' => 'boolean', 'processed_at' => 'datetime'];
    }
}
