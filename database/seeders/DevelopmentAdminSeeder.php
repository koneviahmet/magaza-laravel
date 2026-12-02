<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Administration\Actions\CreateAdminUserAction;
use App\Domain\Administration\Data\AdminUserData;
use App\Models\User;
use App\Support\Auth\Roles;
use Illuminate\Database\Seeder;

/**
 * YALNIZCA YEREL: kullanıcı isteğiyle geçici test hesabı (admin@admin.com / admin).
 * Yayın öncesi kontrol listesinde kaldırılacağı not edildi (docs/SECURITY.md).
 */
class DevelopmentAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isLocal() || User::query()->where('email', 'admin@admin.com')->exists()) {
            return;
        }

        resolve(CreateAdminUserAction::class)->handle(new AdminUserData(
            name: 'Admin', email: 'admin@admin.com', role: Roles::SuperAdmin, password: 'admin',
        ));
    }
}
