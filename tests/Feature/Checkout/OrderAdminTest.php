<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CheckoutSeeder::class);
});

it('shows orders to support staff but not to editors', function (): void {
    $this->actingAs(User::factory()->support()->create())->get('/yonetim/siparisler')->assertOk();
    $this->actingAs(User::factory()->editor()->create())->get('/yonetim/siparisler')->assertForbidden();
});

it('lets admins manage shipping methods', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get('/yonetim/kargo-yontemleri')->assertOk()->assertSee('Standart Kargo');
    $this->actingAs(User::factory()->support()->create())->get('/yonetim/kargo-yontemleri')->assertForbidden();
});
