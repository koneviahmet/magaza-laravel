<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Statik sayfa (Hakkımızda, SSS, İletişim…). Gövde kaydedilirken temizlenir (SaveContentAction).
 *
 * @property int $id
 * @property string $slug
 * @property string $template
 * @property bool $is_published
 * @property bool $is_system
 */
#[Fillable(['title', 'slug', 'body', 'template', 'meta_title', 'meta_description', 'is_published'])]
class Page extends Model
{
    use HasLocalizedTranslations, LogsActivity, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['title', 'body', 'meta_title', 'meta_description'];

    protected $attributes = ['template' => 'default', 'is_published' => false, 'is_system' => false, 'body' => null, 'meta_title' => null, 'meta_description' => null];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'is_system' => 'boolean'];
    }

    /** @param Builder<Page> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function url(): string
    {
        return route('store.page', $this->slug);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('content')->logOnly(['slug', 'is_published', 'template'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
