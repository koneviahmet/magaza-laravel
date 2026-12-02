<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Pages;

use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Content\Models\Post;
use App\Filament\Resources\Content\PostResource;
use App\Filament\Support\Admin;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePosts extends ManageRecords
{
    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->using(fn (array $data): Post => resolve(SaveContentAction::class)->post(null, $data, Admin::id()))];
    }
}
