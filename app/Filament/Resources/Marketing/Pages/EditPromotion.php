<?php

declare(strict_types=1);

namespace App\Filament\Resources\Marketing\Pages;

use App\Domain\Promotion\Actions\SavePromotionAction;
use App\Domain\Promotion\Models\Promotion;
use App\Filament\Resources\Marketing\PromotionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPromotion extends EditRecord
{
    protected static string $resource = PromotionResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return PromotionResource::toForm($data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Promotion $record */
        return resolve(SavePromotionAction::class)->handle($record, PromotionResource::fromForm($data));
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
