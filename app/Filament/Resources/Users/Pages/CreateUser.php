<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Domain\Administration\Actions\CreateAdminUserAction;
use App\Domain\Administration\Data\AdminUserData;
use App\Domain\Administration\Exceptions\AdminUserException;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\Admin;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return resolve(CreateAdminUserAction::class)->handle(AdminUserData::fromArray($data), Admin::user());
        } catch (AdminUserException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt($e->getMessage(), $e->getCode(), $e);
        }
    }
}
