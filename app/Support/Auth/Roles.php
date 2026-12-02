<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;

/**
 * Yönetim rolleri ve yetkileri. Tek kaynak burasıdır; seeder ve testler buradan okur.
 */
enum Roles: string
{
    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Editor = 'editor';
    case Support = 'support';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Süper Admin',
            self::Admin => 'Yönetici',
            self::Editor => 'Editör',
            self::Support => 'Müşteri Destek',
        };
    }

    /**
     * Bu rolü kimler atayabilir: Süper Admin ve Yönetici rolleri yalnızca Süper Admin tarafından atanır.
     */
    public function assignableBy(User $actor): bool
    {
        return $actor->isSuperAdmin() || ! in_array($this, [self::SuperAdmin, self::Admin], true);
    }

    /** @return array<string, string> Form seçenekleri [değer => etiket] */
    public static function options(?User $actor = null): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            if (! $actor instanceof User || $role->assignableBy($actor)) {
                $options[$role->value] = $role->label();
            }
        }

        return $options;
    }

    /**
     * Rolün yetkileri. Süper Admin her şeye erişir (Gate::before), listesi boştur.
     *
     * @return list<Permissions>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [],
            self::Admin => Permissions::cases(),
            self::Editor => [
                Permissions::ManageCatalog,
                Permissions::ManageContent,
                Permissions::ManagePromotions,
            ],
            self::Support => [
                Permissions::ViewOrders,
                Permissions::ManageOrders,
                Permissions::ViewCustomers,
            ],
        };
    }
}
