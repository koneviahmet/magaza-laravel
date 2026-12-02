<?php

declare(strict_types=1);

namespace App\Domain\Order\Events;

use App\Domain\Order\Models\ReturnRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** İade talebi oluşturuldu veya durumu değişti (bildirimler dinler). */
final readonly class ReturnStatusChanged
{
    use Dispatchable;

    public function __construct(public ReturnRequest $rma) {}
}
