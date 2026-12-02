<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Auth\Roles;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('creates the first super admin', function (): void {
    $this->artisan('store:make-admin', ['--name' => 'Kurucu', '--email' => 'kurucu@tesbih.test'])
        ->expectsQuestion('Şifre', 'Guclu-Sifre-789')
        ->assertSuccessful();

    expect(User::query()->where('email', 'kurucu@tesbih.test')->firstOrFail()->role())->toBe(Roles::SuperAdmin);
});

it('refuses a duplicate email', function (): void {
    User::factory()->create(['email' => 'kurucu@tesbih.test']);

    $this->artisan('store:make-admin', ['--name' => 'Kurucu', '--email' => 'kurucu@tesbih.test'])
        ->expectsQuestion('Şifre', 'Guclu-Sifre-789')
        ->assertFailed();
});
