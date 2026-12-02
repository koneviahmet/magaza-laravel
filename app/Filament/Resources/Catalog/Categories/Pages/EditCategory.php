<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Categories\Pages;

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Filament\Resources\Catalog\Categories\CategoryResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Category $record */
        try {
            return resolve(CategoryActions::class)->save($data, $record);
        } catch (CatalogRuleViolation $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt($e->getMessage(), $e->getCode(), $e);
        }
    }
}
