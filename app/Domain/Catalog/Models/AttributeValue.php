<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $attribute_id
 * @property string $slug
 */
#[Fillable(['attribute_id', 'value', 'slug', 'swatch', 'position'])]
class AttributeValue extends Model
{
    use HasLocalizedTranslations;

    /** @var list<string> */
    public array $translatable = ['value'];

    protected $attributes = ['position' => 0];

    /** @return BelongsTo<Attribute, $this> */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }
}
