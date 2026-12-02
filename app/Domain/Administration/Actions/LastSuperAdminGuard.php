<?php

declare(strict_types=1);

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Exceptions\AdminUserException;
use App\Models\User;
use App\Support\Auth\Roles;

/**
 * Sistemde en az bir aktif Süper Admin kalmasını garanti eder.
 * Transaction içinde çağrılmalıdır (satırlar kilitlenir).
 */
final class LastSuperAdminGuard
{
    public static function ensureAnotherExists(User $leaving): void
    {
        $others = User::query()
            ->role(Roles::SuperAdmin->value)
            ->where('is_active', true)
            ->whereKeyNot($leaving->getKey())
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw AdminUserException::lastSuperAdmin();
        }
    }
}
