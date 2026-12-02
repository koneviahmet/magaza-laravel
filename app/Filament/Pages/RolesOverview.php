<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use App\Support\Auth\Roles;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Rol × yetki matrisi (salt okunur). Roller kodda tanımlıdır: app/Support/Auth. */
class RolesOverview extends Page
{
    protected string $view = 'filament.pages.roles-overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 11;

    protected static ?string $navigationLabel = 'Roller ve yetkiler';

    protected static ?string $title = 'Roller ve yetkiler';

    protected static ?string $slug = 'roller';

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageUsers->value);
    }

    /** @return array{roles: list<Roles>, permissions: list<Permissions>} */
    protected function getViewData(): array
    {
        return ['roles' => Roles::cases(), 'permissions' => Permissions::cases()];
    }
}
