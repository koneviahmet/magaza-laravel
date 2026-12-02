<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\Auth\Permissions;

/**
 * Not: Süper Admin Gate::before ile her yeteneğe sahiptir; "kendini pasifleştiremez",
 * "son Süper Admin" gibi kurallar ayrıca Action'larda uygulanır.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permissions::ManageUsers->value);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->can(Permissions::ManageUsers->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permissions::ManageUsers->value);
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can(Permissions::ManageUsers->value)
            && (! $target->isSuperAdmin() || $actor->isSuperAdmin());
    }

    public function delete(User $actor, User $target): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    public function restore(User $actor, User $target): bool
    {
        return false;
    }

    public function forceDelete(User $actor, User $target): bool
    {
        return false;
    }
}
