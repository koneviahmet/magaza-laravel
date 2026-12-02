<?php

declare(strict_types=1);

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Exceptions\AdminUserException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Yönetici silinmez; pasifleştirilir (denetim izinde kim olduğu korunur).
 */
final class SetAdminUserActiveAction
{
    public function handle(User $user, bool $active, User $actor): User
    {
        if ($user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            throw AdminUserException::cannotEditSuperAdmin();
        }

        if (! $active && $user->is($actor)) {
            throw AdminUserException::cannotDeactivateSelf();
        }

        return DB::transaction(function () use ($user, $active, $actor): User {
            if (! $active && $user->isSuperAdmin()) {
                LastSuperAdminGuard::ensureAnotherExists($user);
            }

            $user->forceFill(['is_active' => $active, 'remember_token' => null])->save();

            // Açık oturumlar bir sonraki istekte canAccessPanel() ile reddedilir (oturumlar Redis'te);
            // remember_token sıfırlandığı için "beni hatırla" çerezi de geçersizleşir.

            activity('users')->performedOn($user)->causedBy($actor)
                ->log($active ? 'Yönetici aktifleştirildi' : 'Yönetici pasifleştirildi');

            return $user;
        });
    }
}
