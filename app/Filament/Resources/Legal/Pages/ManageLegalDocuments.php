<?php

declare(strict_types=1);

namespace App\Filament\Resources\Legal\Pages;

use App\Filament\Resources\Legal\LegalDocumentResource;
use Filament\Resources\Pages\ManageRecords;

class ManageLegalDocuments extends ManageRecords
{
    protected static string $resource = LegalDocumentResource::class;
}
