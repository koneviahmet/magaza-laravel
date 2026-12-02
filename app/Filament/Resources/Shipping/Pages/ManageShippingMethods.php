<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shipping\Pages;

use App\Filament\Resources\Shipping\ShippingMethodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageShippingMethods extends ManageRecords
{
    protected static string $resource = ShippingMethodResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => ShippingMethodResource::fromForm($data))];
    }
}
