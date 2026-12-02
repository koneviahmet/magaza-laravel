<?php

declare(strict_types=1);

namespace App\Domain\Administration\Exceptions;

use App\Support\Auth\Roles;
use DomainException;

/**
 * Yönetici kullanıcı kuralları. Süper Admin Gate::before ile tüm yetkilere sahip olduğundan
 * bu kurallar Policy'de değil Action'larda uygulanır.
 */
final class AdminUserException extends DomainException
{
    public static function cannotDeactivateSelf(): self
    {
        return new self('Kendi hesabınızı pasifleştiremezsiniz.');
    }

    public static function lastSuperAdmin(): self
    {
        return new self('Son aktif Süper Admin pasifleştirilemez veya rolü değiştirilemez.');
    }

    public static function cannotAssignRole(Roles $role): self
    {
        return new self("\"{$role->label()}\" rolünü atama yetkiniz yok.");
    }

    public static function cannotEditSuperAdmin(): self
    {
        return new self('Süper Admin hesabını yalnızca bir Süper Admin düzenleyebilir.');
    }
}
