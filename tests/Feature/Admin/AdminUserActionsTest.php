<?php

declare(strict_types=1);

use App\Domain\Administration\Actions\CreateAdminUserAction;
use App\Domain\Administration\Actions\SetAdminUserActiveAction;
use App\Domain\Administration\Actions\UpdateAdminUserAction;
use App\Domain\Administration\Data\AdminUserData;
use App\Domain\Administration\Exceptions\AdminUserException;
use App\Models\User;
use App\Support\Auth\Roles;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function adminData(Roles $role, array $overrides = []): AdminUserData
{
    return AdminUserData::fromArray([
        'name' => 'Deneme', 'email' => fake()->unique()->safeEmail(), 'role' => $role, ...$overrides,
    ]);
}

it('creates an admin user with a role and hashed password', function (): void {
    $user = resolve(CreateAdminUserAction::class)->handle(adminData(Roles::Editor, ['password' => 'Guclu-Sifre-123']), User::factory()->admin()->create());

    expect($user->role())->toBe(Roles::Editor)
        ->and($user->password)->not->toBe('Guclu-Sifre-123');
    $this->assertDatabaseHas('activity_log', ['description' => 'Yönetici oluşturuldu']);
});

it('stops admins from assigning admin or super admin roles', function (Roles $role): void {
    resolve(CreateAdminUserAction::class)->handle(adminData($role), User::factory()->admin()->create());
})->with([Roles::Admin, Roles::SuperAdmin])->throws(AdminUserException::class);

it('lets super admins assign any role', function (): void {
    $user = resolve(CreateAdminUserAction::class)->handle(adminData(Roles::Admin), User::factory()->superAdmin()->create());

    expect($user->role())->toBe(Roles::Admin);
});

it('prevents deactivating yourself', function (): void {
    $super = User::factory()->superAdmin()->create();
    User::factory()->superAdmin()->create();

    resolve(SetAdminUserActiveAction::class)->handle($super, false, $super);
})->throws(AdminUserException::class, 'Kendi hesabınızı');

it('protects the last active super admin', function (): void {
    $only = User::factory()->superAdmin()->create();
    $other = User::factory()->superAdmin()->inactive()->create();

    resolve(UpdateAdminUserAction::class)->handle($only, adminData(Roles::Admin, ['email' => $only->email]), $other);
})->throws(AdminUserException::class, 'Son aktif Süper Admin');

it('deactivates another super admin when one remains', function (): void {
    $a = User::factory()->superAdmin()->create();
    $b = User::factory()->superAdmin()->create();

    resolve(SetAdminUserActiveAction::class)->handle($b, false, $a);

    expect($b->fresh()->is_active)->toBeFalse();
});

it('logs role changes', function (): void {
    $editor = User::factory()->editor()->create();

    resolve(UpdateAdminUserAction::class)->handle($editor, adminData(Roles::Support, ['email' => $editor->email]), User::factory()->admin()->create());

    expect($editor->fresh()->role())->toBe(Roles::Support);
    $this->assertDatabaseHas('activity_log', ['description' => 'Rol değiştirildi']);
});

it('never logs passwords or 2FA secrets', function (): void {
    $user = User::factory()->superAdmin()->create();
    $user->update(['password' => 'Yeni-Sifre-456', 'name' => 'Yeni Ad']);

    $json = Activity::query()->get()->toJson();

    expect($json)->not->toContain('Yeni-Sifre-456')->not->toContain('app_authentication');
});
