<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Reviews\Pages;

use App\Filament\Resources\Catalog\Reviews\ProductReviewResource;
use Filament\Resources\Pages\ListRecords;

class ListProductReviews extends ListRecords
{
    protected static string $resource = ProductReviewResource::class;
}
