<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Domain\Administration\Actions\UpdateAdminUserAction;
use App\Domain\Administration\Data\AdminUserData;
use App\Domain\Administration\Exceptions\AdminUserException;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\Admin;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $record */
        $record = $this->getRecord();
        $data['role'] = $record->role()?->value;

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        try {
            return resolve(UpdateAdminUserAction::class)->handle($record, AdminUserData::fromArray($data), Admin::user());
        } catch (AdminUserException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt($e->getMessage(), $e->getCode(), $e);
        }
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
