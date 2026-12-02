<?php

declare(strict_types=1);

namespace App\Filament\Resources\Legal\Pages;

use App\Filament\Resources\Legal\DataSubjectRequestResource;
use Filament\Resources\Pages\ManageRecords;

class ManageDataSubjectRequests extends ManageRecords
{
    protected static string $resource = DataSubjectRequestResource::class;
}
