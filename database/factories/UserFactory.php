<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\Auth\Roles;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    /** 2FA kurulu (panel testlerinde MFA kurulum sayfasına yönlenmemek için). */
    public function withTwoFactor(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->saveAppAuthenticationSecret((new Google2FA)->generateSecretKey());
        });
    }

    public function withRole(Roles $role): static
    {
        return $this->afterCreating(fn (User $user): User => $user->assignRole($role->value));
    }

    public function superAdmin(): static
    {
        return $this->withRole(Roles::SuperAdmin)->withTwoFactor();
    }

    public function admin(): static
    {
        return $this->withRole(Roles::Admin)->withTwoFactor();
    }

    public function editor(): static
    {
        return $this->withRole(Roles::Editor)->withTwoFactor();
    }

    public function support(): static
    {
        return $this->withRole(Roles::Support)->withTwoFactor();
    }
}
