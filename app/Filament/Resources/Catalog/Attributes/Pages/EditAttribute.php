<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Attributes\Pages;

use App\Filament\Resources\Catalog\Attributes\AttributeResource;
use Filament\Resources\Pages\EditRecord;

class EditAttribute extends EditRecord
{
    protected static string $resource = AttributeResource::class;
}
