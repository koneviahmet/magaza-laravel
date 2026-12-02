<?php

declare(strict_types=1);

namespace App\Filament\Resources\Marketing\Pages;

use App\Domain\Promotion\Actions\SavePromotionAction;
use App\Filament\Resources\Marketing\PromotionResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePromotion extends CreateRecord
{
    protected static string $resource = PromotionResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return resolve(SavePromotionAction::class)->handle(null, PromotionResource::fromForm($data));
    }

    protected function getRedirectUrl(): string
    {
        return PromotionResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
