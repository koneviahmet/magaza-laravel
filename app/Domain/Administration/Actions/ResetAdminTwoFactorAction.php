<?php

declare(strict_types=1);

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Exceptions\AdminUserException;
use App\Models\User;

/**
 * Telefonunu kaybeden yöneticinin 2FA'sını sıfırlar; bir sonraki girişte yeniden kurar.
 */
final class ResetAdminTwoFactorAction
{
    public function handle(User $user, User $actor): void
    {
        if (! $actor->isSuperAdmin()) {
            throw new AdminUserException('2FA sıfırlamayı yalnızca Süper Admin yapabilir.');
        }

        $user->saveAppAuthenticationSecret(null);
        $user->saveAppAuthenticationRecoveryCodes(null);

        activity('users')->performedOn($user)->causedBy($actor)->log('2FA sıfırlandı');
    }
}
