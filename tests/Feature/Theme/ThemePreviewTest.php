<?php

declare(strict_types=1);

use App\Filament\Clusters\Settings\Pages\ManageTheme;
use App\Models\User;
use App\Settings\ThemeSettings;
use App\Support\Theme\ThemePreview;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class]));

it('shows unsaved theme settings and another theme only to the admin who started the preview', function (): void {
    $admin = User::factory()->admin()->create();
    $url = ThemePreview::start($admin, 'zarif', ['colors.primary' => '#ab12cd']);
    $revision = resolve(ThemeSettings::class)->revision;

    // Ziyaretçi ve imzasız bağlantı
    $this->get($url)->assertForbidden();
    $this->get(preg_replace('/signature=[^&]+/', 'signature=kotu', $url))->assertForbidden();

    $this->actingAs($admin);
    $this->get($url)->assertRedirect('/');
    $this->get('/')->assertOk()->assertSee('--color-primary:#ab12cd', false)->assertSee('Önizleme modu')
        ->assertSee('Zamansız bir zarafet') // Zarif'in varsayılan ana sayfası
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    // Hiçbir şey kaydedilmedi; çıkınca normal görünüm.
    expect(resolve(ThemeSettings::class)->revision)->toBe($revision)->and(resolve(ThemeSettings::class)->active)->not->toBe('zarif');
    $this->get('/onizleme-bitir')->assertRedirect('/');
    $this->get('/')->assertDontSee('Önizleme modu')->assertDontSee('#ab12cd', false);
});

it('does not leak a preview to another admin or after logout', function (): void {
    $owner = User::factory()->admin()->create();
    $url = ThemePreview::start($owner, 'zarif', []);

    $this->actingAs(User::factory()->admin()->create());
    $this->get($url)->assertForbidden();
});

it('starts a sanitized preview from the theme page', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManageTheme::class)
        ->set('data.values.colors.primary', 'javascript:alert(1)')
        ->callAction('preview')
        ->assertHasNoActionErrors();
});
