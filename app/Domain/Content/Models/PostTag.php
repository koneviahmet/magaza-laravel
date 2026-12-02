<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Blog etiketi. Ad yalnızca site dilinde (etiketler serbest metin; çeviri gerekirse kategori kullanılır).
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 */
#[Fillable(['name', 'slug'])]
class PostTag extends Model
{
    /** Etiket sayfası bu sayıdan az yazıda noindex ve site haritası dışı (zayıf içerik). */
    public const int MIN_POSTS_FOR_INDEX = 2;

    /** @return BelongsToMany<Post, $this> */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class);
    }

    public function url(): string
    {
        return route('store.blog.tag', $this->slug);
    }
}
