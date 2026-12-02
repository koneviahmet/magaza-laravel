<?php

declare(strict_types=1);

namespace App\Policies\Catalog;

use App\Domain\Catalog\Models\StockMovement;
use App\Models\User;
use App\Support\Auth\Permissions;

/** Stok hareketleri salt okunur. */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function view(User $user, StockMovement $movement): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockMovement $movement): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $movement): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
