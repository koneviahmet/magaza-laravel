<?php

declare(strict_types=1);

namespace App\Policies\Catalog;

use App\Models\User;
use App\Support\Auth\Permissions;
use Illuminate\Database\Eloquent\Model;

/**
 * Katalog varlıkları (kategori, marka, özellik, ürün, varyant, rozet, yorum) için ortak yetki:
 * "Kataloğu yönet" (Süper Admin, Yönetici, Editör). Fiziksel silme yok.
 */
class CatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->can(Permissions::ManageCatalog->value);
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    /** Maliyet fiyatı yalnızca raporlama yetkisi olanlara. */
    public function viewCost(User $user, ?Model $model = null): bool
    {
        return $user->can(Permissions::ViewReports->value);
    }
}
