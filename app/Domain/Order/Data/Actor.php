<?php

declare(strict_types=1);

namespace App\Domain\Order\Data;

use App\Models\User;

/** Bir sipariş işlemini kim yaptı: customer | admin | system | gateway. */
final readonly class Actor
{
    public function __construct(public string $type, public ?int $id = null) {}

    public static function admin(User $user): self
    {
        return new self('admin', $user->id);
    }

    public static function system(): self
    {
        return new self('system');
    }

    public static function customer(?int $customerId = null): self
    {
        return new self('customer', $customerId);
    }
}
