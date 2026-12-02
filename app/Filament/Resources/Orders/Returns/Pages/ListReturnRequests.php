<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Returns\Pages;

use App\Filament\Resources\Orders\Returns\ReturnRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListReturnRequests extends ListRecords
{
    protected static string $resource = ReturnRequestResource::class;
}
