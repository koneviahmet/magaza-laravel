<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property string $body @property bool $is_customer_visible */
#[Guarded(['*'])]
class OrderNote extends Model
{
    protected function casts(): array
    {
        return ['is_customer_visible' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
