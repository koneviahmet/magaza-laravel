<?php

declare(strict_types=1);

namespace Plugins\Webhook\Filament\Pages;

use Filament\Resources\Pages\ListRecords;
use Plugins\Webhook\Filament\DeliveryResource;

class ListDeliveries extends ListRecords
{
    protected static string $resource = DeliveryResource::class;
}
