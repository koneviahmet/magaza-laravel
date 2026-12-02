<?php

declare(strict_types=1);

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Data\AdminUserData;
use App\Domain\Administration\Exceptions\AdminUserException;
use App\Models\User;
use App\Support\Auth\Roles;
use Illuminate\Support\Facades\DB;

final class UpdateAdminUserAction
{
    public function handle(User $user, AdminUserData $data, User $actor): User
    {
        if ($user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            throw AdminUserException::cannotEditSuperAdmin();
        }

        $oldRole = $user->role();

        if ($oldRole !== $data->role && ! $data->role->assignableBy($actor)) {
            throw AdminUserException::cannotAssignRole($data->role);
        }

        if ($user->is($actor) && ! $data->isActive) {
            throw AdminUserException::cannotDeactivateSelf();
        }

        $losesSuperAdmin = $oldRole === Roles::SuperAdmin
            && ($data->role !== Roles::SuperAdmin || ! $data->isActive);

        return DB::transaction(function () use ($user, $data, $actor, $oldRole, $losesSuperAdmin): User {
            if ($losesSuperAdmin) {
                LastSuperAdminGuard::ensureAnotherExists($user);
            }

            $attributes = [
                'name' => $data->name,
                'email' => $data->email,
                'locale' => $data->locale,
                'is_active' => $data->isActive,
            ];

            if ($data->password !== null) {
                $attributes['password'] = $data->password;
            }

            $user->update($attributes);

            if ($oldRole !== $data->role) {
                $user->syncRoles([$data->role->value]);

                activity('users')
                    ->performedOn($user)
                    ->causedBy($actor)
                    ->withProperties(['old' => ['role' => $oldRole?->value], 'attributes' => ['role' => $data->role->value]])
                    ->log('Rol değiştirildi');
            }

            return $user;
        });
    }
}
