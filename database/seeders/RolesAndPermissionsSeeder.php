<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Auth\Permissions;
use App\Support\Auth\Roles;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rolleri ve yetkileri oluşturur. Tekrar çalıştırılabilir (idempotent).
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissions::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (Roles::cases() as $role) {
            Role::findOrCreate($role->value, 'web')
                ->syncPermissions(array_map(fn (Permissions $p): string => $p->value, $role->permissions()));
        }
    }
}
