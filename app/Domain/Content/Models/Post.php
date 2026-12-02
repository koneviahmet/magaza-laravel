<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Blog yazısı. `published_at` boş = taslak; gelecek tarih = zamanlanmış.
 *
 * @property int $id
 * @property string $slug
 * @property int|null $post_category_id
 * @property int $reading_minutes
 * @property bool $is_featured
 * @property Carbon|null $published_at
 */
#[Fillable(['post_category_id', 'title', 'slug', 'excerpt', 'body', 'meta_title', 'meta_description', 'is_featured', 'published_at'])]
class Post extends Model implements HasMedia
{
    use HasLocalizedTranslations, InteractsWithMedia, LogsActivity, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['title', 'excerpt', 'body', 'meta_title', 'meta_description'];

    protected $attributes = ['is_featured' => false, 'reading_minutes' => 1, 'excerpt' => null, 'body' => null, 'meta_title' => null, 'meta_description' => null, 'published_at' => null, 'post_category_id' => null, 'author_id' => null];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'is_featured' => 'boolean'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('card')->queued()->fit(Fit::Crop, 800, 450)->format('webp');
    }

    /** @return BelongsTo<PostCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class, 'post_category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsToMany<PostTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PostTag::class)->orderBy('name');
    }

    /** @param Builder<Post> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->isPast();
    }

    public function url(): string
    {
        return route('store.blog.show', $this->slug);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('content')->logOnly(['slug', 'published_at', 'post_category_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
