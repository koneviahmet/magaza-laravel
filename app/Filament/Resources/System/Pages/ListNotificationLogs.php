<?php

declare(strict_types=1);

namespace App\Filament\Resources\System\Pages;

use App\Filament\Resources\System\NotificationLogResource;
use Filament\Resources\Pages\ListRecords;

class ListNotificationLogs extends ListRecords
{
    protected static string $resource = NotificationLogResource::class;
}
