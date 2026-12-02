<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Models;

use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/**
 * Sipariş anındaki indirim kopyası — kampanya sonradan değişse de değişmez.
 *
 * @property string $label
 * @property Money $amount
 * @property string|null $coupon_code
 * @property string $target
 */
#[Guarded(['*'])]
class OrderAdjustment extends Model
{
    public const null UPDATED_AT = null;

    protected function casts(): array
    {
        return ['amount' => MoneyCast::class];
    }
}
