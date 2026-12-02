<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use App\Domain\Catalog\Models\Category;
use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;

/**
 * Menü bağlantısı. Bağlantı hedefi türüne göre çözülür; dış bağlantılar yalnızca https:// (javascript: vb. engelli).
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $link_type
 * @property int|null $linkable_id
 * @property string|null $url
 * @property string|null $route_name
 * @property bool $open_in_new_tab
 * @property bool $is_active
 */
#[Fillable(['parent_id', 'label', 'link_type', 'linkable_id', 'url', 'route_name', 'open_in_new_tab', 'is_active', 'sort_order'])]
class MenuItem extends Model
{
    use HasLocalizedTranslations;

    public const array LINK_TYPES = ['category' => 'Kategori', 'page' => 'Sayfa', 'post' => 'Blog yazısı', 'route' => 'Mağaza sayfası', 'url' => 'Adres'];

    /** Menüye eklenebilecek sabit mağaza sayfaları (rota adı => etiket). */
    public const array ROUTES = [
        'store.home' => 'Ana sayfa', 'store.search' => 'Tüm ürünler', 'store.blog.index' => 'Blog',
        'store.contact' => 'İletişim', 'store.order.lookup' => 'Sipariş takibi', 'login' => 'Giriş / Hesabım',
    ];

    /** @var list<string> */
    public array $translatable = ['label'];

    protected $attributes = ['open_in_new_tab' => false, 'is_active' => true, 'sort_order' => 0, 'parent_id' => null, 'linkable_id' => null, 'url' => null, 'route_name' => null];

    protected function casts(): array
    {
        return ['open_in_new_tab' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Menu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    /** @return HasMany<MenuItem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /** Hedef adres; hedef yayında değilse null (menüde gösterilmez). */
    public function resolveUrl(): ?string
    {
        return match ($this->link_type) {
            'url' => self::safeUrl($this->url),
            'route' => $this->route_name !== null && Route::has($this->route_name) ? route($this->route_name, absolute: false) : null,
            'page' => ($p = Page::query()->published()->find($this->linkable_id)) ? route('store.page', $p->slug, false) : null,
            'post' => ($p = Post::query()->published()->find($this->linkable_id)) ? route('store.blog.show', $p->slug, false) : null,
            'category' => ($c = Category::query()->where('is_active', true)->find($this->linkable_id)) ? route('store.category', $c->slug, false) : null,
            default => null,
        };
    }

    public static function safeUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        return str_starts_with($url, 'https://') || (str_starts_with($url, '/') && ! str_starts_with($url, '//')) ? $url : null;
    }
}
