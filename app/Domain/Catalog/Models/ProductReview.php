<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\ReviewStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property ReviewStatus $status
 * @property int $rating
 */
#[Fillable(['product_id', 'customer_id', 'author_name', 'author_email', 'rating', 'title', 'body', 'locale', 'status', 'is_verified_purchase', 'reply'])]
#[Hidden(['author_email'])]
class ProductReview extends Model
{
    use SoftDeletes;

    protected $attributes = ['status' => 'pending', 'locale' => 'tr', 'is_verified_purchase' => false];

    protected function casts(): array
    {
        return ['status' => ReviewStatus::class, 'is_verified_purchase' => 'boolean', 'moderated_at' => 'datetime', 'rating' => 'integer'];
    }

    /** @param Builder<ProductReview> $query */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('status', ReviewStatus::Approved);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }
}
