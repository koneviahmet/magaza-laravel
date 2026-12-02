<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Categories\Pages;

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Filament\Resources\Catalog\Categories\CategoryResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return resolve(CategoryActions::class)->save($data);
        } catch (CatalogRuleViolation $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt($e->getMessage(), $e->getCode(), $e);
        }
    }
}
