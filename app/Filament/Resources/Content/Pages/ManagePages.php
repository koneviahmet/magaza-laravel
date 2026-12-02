<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Pages;

use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Content\Models\Page;
use App\Filament\Resources\Content\PageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePages extends ManageRecords
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->using(fn (array $data): Page => resolve(SaveContentAction::class)->page(null, $data))];
    }
}
