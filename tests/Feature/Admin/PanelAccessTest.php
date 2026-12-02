<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Auth\Roles;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('redirects guests to the login page', function (): void {
    $this->get('/yonetim')->assertRedirect('/yonetim/login');
});

it('shows the Turkish login page', function (): void {
    $this->get('/yonetim/login')->assertOk()->assertSee('Giriş');
});

it('forbids users without an admin role', function (): void {
    $this->actingAs(User::factory()->withTwoFactor()->create())->get('/yonetim')->assertForbidden();
});

it('forbids inactive admins', function (): void {
    $this->actingAs(User::factory()->admin()->inactive()->create())->get('/yonetim')->assertForbidden();
});

it('forces two factor setup before using the panel', function (): void {
    $user = User::factory()->withRole(Roles::Admin)->create();

    $this->actingAs($user)->get('/yonetim')->assertRedirectContains('multi-factor-authentication');
});

// Not: Filament bu değeri rota kaydında okur; gerçek uygulamada .env açılışta okunur.
it('allows skipping 2FA locally when disabled by config', function (): void {
    config(['store.admin_require_2fa' => false]);

    expect(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired())->toBeFalse();
});

it('always requires 2FA in production even if disabled by config', function (): void {
    config(['store.admin_require_2fa' => false]);
    app()->detectEnvironment(fn (): string => 'production');

    expect(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired())->toBeTrue();
});

it('lets every role reach the dashboard once 2FA is set up', function (string $state): void {
    $this->actingAs(User::factory()->{$state}()->create())->get('/yonetim')->assertOk();
})->with(['superAdmin', 'admin', 'editor', 'support']);

it('restricts screens by permission', function (string $state, string $url, int $status): void {
    $this->actingAs(User::factory()->{$state}()->create())->get($url)->assertStatus($status);
})->with([
    ['admin', '/yonetim/ayarlar/genel', 200],
    ['editor', '/yonetim/ayarlar/genel', 403],
    ['support', '/yonetim/ayarlar/ticari', 403],
    ['admin', '/yonetim/yoneticiler', 200],
    ['editor', '/yonetim/yoneticiler', 403],
    ['admin', '/yonetim/aktivite', 200],
    ['editor', '/yonetim/aktivite', 403],
    ['admin', '/yonetim/roller', 200],
    ['support', '/yonetim/roller', 403],
]);

it('blocks admins from editing a super admin by direct url', function (): void {
    $super = User::factory()->superAdmin()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get("/yonetim/yoneticiler/{$super->id}/edit")
        ->assertForbidden();
});

it('returns 404 for IPs outside the allow list', function (): void {
    config(['store.admin_allowed_ips' => ['10.0.0.0/24']]);

    $this->get('/yonetim/login')->assertNotFound();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->get('/yonetim/login')->assertOk();
});

it('records logins and masks failed login emails', function (): void {
    $user = User::factory()->admin()->create(['password' => 'secret-pass-123']);

    auth()->attempt(['email' => $user->email, 'password' => 'secret-pass-123']);
    auth()->attempt(['email' => 'hacker@example.com', 'password' => 'wrong']);

    expect($user->fresh()->last_login_at)->not->toBeNull();
    $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'description' => 'Giriş yapıldı']);

    $failed = Activity::query()->where('description', 'Başarısız giriş denemesi')->firstOrFail();
    expect($failed->properties['email'])->toBe('h***@example.com')
        ->and(json_encode($failed->properties))->not->toContain('wrong');
});
