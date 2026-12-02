<?php

declare(strict_types=1);

use App\Filament\Clusters\Settings\Pages\ManageCommerceSettings;
use App\Filament\Clusters\Settings\Pages\ManageGeneralSettings;
use App\Filament\Clusters\Settings\Pages\ManageSeoSettings;
use App\Models\User;
use App\Settings\CommerceSettings;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->admin()->create());
});

it('saves general settings and logs the change', function (): void {
    Livewire::test(ManageGeneralSettings::class)
        ->set('data.store_name', 'Kehribar Evi')
        ->set('data.email', 'info@kehribar.test')
        ->call('save')
        ->assertHasNoErrors();

    expect(resolve(GeneralSettings::class)->refresh()->store_name)->toBe('Kehribar Evi');
    $this->assertDatabaseHas('activity_log', ['log_name' => 'settings']);
});

it('validates general settings', function (): void {
    Livewire::test(ManageGeneralSettings::class)
        ->set('data.store_name', '')
        ->set('data.email', 'gecersiz')
        ->call('save')
        ->assertHasErrors(['data.store_name', 'data.email']);
});

it('keeps only https social links', function (): void {
    Livewire::test(ManageGeneralSettings::class)
        ->set('data.social_links', ['instagram' => 'https://instagram.com/tesbih', 'kotu' => 'javascript:alert(1)'])
        ->call('save');

    expect(resolve(GeneralSettings::class)->refresh()->social_links)->toBe(['instagram' => 'https://instagram.com/tesbih']);
});

it('requires the default VAT rate to be one of the rates', function (): void {
    Livewire::test(ManageCommerceSettings::class)
        ->set('data.vat_rates', ['1', '10'])
        ->set('data.default_vat_rate', 20)
        ->call('save')
        ->assertHasErrors(['data.default_vat_rate']);

    Livewire::test(ManageCommerceSettings::class)
        ->set('data.vat_rates', ['20', '1', '10'])
        ->set('data.default_vat_rate', 10)
        ->call('save')
        ->assertHasNoErrors();

    expect(resolve(CommerceSettings::class)->refresh()->vat_rates)->toBe([1, 10, 20]);
});

it('requires %s in the SEO title template', function (): void {
    Livewire::test(ManageSeoSettings::class)
        ->set('data.title_template', 'Sabit başlık')
        ->call('save')
        ->assertHasErrors(['data.title_template']);
});
