<?php

declare(strict_types=1);

namespace App\Domain\Administration\Data;

use App\Support\Auth\Roles;

final readonly class AdminUserData
{
    public function __construct(
        public string $name,
        public string $email,
        public Roles $role,
        public string $locale = 'tr',
        public bool $isActive = true,
        public ?string $password = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) $data['name'],
            email: mb_strtolower(trim((string) $data['email'])),
            role: $data['role'] instanceof Roles ? $data['role'] : Roles::from((string) $data['role']),
            locale: (string) ($data['locale'] ?? 'tr'),
            isActive: (bool) ($data['is_active'] ?? true),
            password: filled($data['password'] ?? null) ? (string) $data['password'] : null,
        );
    }
}
