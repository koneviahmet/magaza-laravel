<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Badges\Pages;

use App\Filament\Resources\Catalog\Badges\BadgeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBadges extends ManageRecords
{
    protected static string $resource = BadgeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
