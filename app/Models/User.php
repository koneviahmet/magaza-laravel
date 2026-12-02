<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Auth\Roles;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * Yönetim paneli kullanıcısı. Mağaza müşterileri ayrı `customers` tablosundadır (K-012).
 *
 * @property bool $is_active
 * @property string $locale
 */
#[Fillable(['name', 'email', 'password', 'locale', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, LogsActivity, Notifiable, SoftDeletes;

    /** Veritabanı varsayılanlarıyla aynı (sıkı modda bellekteki kayıtta da bulunsun). */
    protected $attributes = [
        'is_active' => true,
        'locale' => 'tr',
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** Panele yalnızca aktif ve tanımlı bir yönetim rolüne sahip kullanıcılar girer. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active
            && $this->hasAnyRole(array_map(fn (Roles $r): string => $r->value, Roles::cases()));
    }

    public function role(): ?Roles
    {
        $name = $this->getRoleNames()->first();

        return $name !== null ? Roles::tryFrom($name) : null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Roles::SuperAdmin->value);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->app_authentication_secret);
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Şifre, token ve 2FA alanları asla loglanmaz.
        return LogOptions::defaults()
            ->useLogName('users')
            ->logOnly(['name', 'email', 'locale', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
