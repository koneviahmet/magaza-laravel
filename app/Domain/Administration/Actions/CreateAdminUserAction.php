<?php

declare(strict_types=1);

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Data\AdminUserData;
use App\Domain\Administration\Exceptions\AdminUserException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateAdminUserAction
{
    /** @param User|null $actor null: konsol komutu (ilk kurulum) */
    public function handle(AdminUserData $data, ?User $actor = null): User
    {
        if ($actor instanceof User && ! $data->role->assignableBy($actor)) {
            throw AdminUserException::cannotAssignRole($data->role);
        }

        return DB::transaction(function () use ($data, $actor): User {
            $user = User::query()->create([
                'name' => $data->name,
                'email' => $data->email,
                // Şifre verilmezse rastgele; kullanıcı "şifremi unuttum" ile belirler.
                'password' => $data->password ?? Str::password(32),
                'locale' => $data->locale,
                'is_active' => $data->isActive,
            ]);

            $user->syncRoles([$data->role->value]);

            activity('users')
                ->performedOn($user)
                ->causedBy($actor)
                ->withProperties(['role' => $data->role->value])
                ->log('Yönetici oluşturuldu');

            return $user;
        });
    }
}
