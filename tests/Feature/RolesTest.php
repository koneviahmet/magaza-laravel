<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Auth\Permissions;
use App\Support\Auth\Roles;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('creates every role', function (): void {
    foreach (Roles::cases() as $role) {
        $this->assertDatabaseHas('roles', ['name' => $role->value]);
    }
});

it('gives super admin every permission', function (): void {
    $user = User::factory()->create()->assignRole(Roles::SuperAdmin->value);

    expect($user->can(Permissions::ManageSettings->value))->toBeTrue()
        ->and($user->can('anything-else'))->toBeTrue();
});

it('limits editor permissions', function (): void {
    $user = User::factory()->create()->assignRole(Roles::Editor->value);

    expect($user->can(Permissions::ManageCatalog->value))->toBeTrue()
        ->and($user->can(Permissions::ManageSettings->value))->toBeFalse()
        ->and($user->can(Permissions::ViewOrders->value))->toBeFalse();
});

it('is safe to run the seeder twice', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::query()->count())->toBe(count(Roles::cases()));
});

it('hides horizon from users without system permission outside local', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $editor = User::factory()->create()->assignRole(Roles::Editor->value);
    $admin = User::factory()->create()->assignRole(Roles::Admin->value);

    $this->actingAs($editor)->get('/yonetim/horizon')->assertForbidden();
    $this->actingAs($admin)->get('/yonetim/horizon')->assertOk();
});
