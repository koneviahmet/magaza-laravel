<?php

declare(strict_types=1);

namespace App\Domain\Content\Actions;

use App\Domain\Catalog\Support\SlugGenerator;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\Post;
use App\Domain\Content\Models\PostTag;
use App\Support\Html\HtmlSanitizer;
use Illuminate\Support\Facades\DB;

/**
 * Sayfa ve blog yazısı kaydı: gövde HTML'i temizlenir, slug benzersizleştirilir,
 * slug değişirse eski adres otomatik 301 ile yeni adrese yönlenir.
 */
final readonly class SaveContentAction
{
    public function __construct(private RecordSlugRedirectAction $redirects) {}

    /** @param array<string, mixed> $data */
    public function page(?Page $page, array $data): Page
    {
        return DB::transaction(function () use ($page, $data): Page {
            $page ??= new Page;
            $oldUrl = $page->exists ? $page->url() : null;
            $data['slug'] = SlugGenerator::unique(filled($data['slug'] ?? null) ? (string) $data['slug'] : (string) $data['title'], Page::class, $page->id);
            $data['body'] = HtmlSanitizer::clean($data['body'] ?? null);
            $page->fill($data)->save();

            if ($oldUrl !== null) {
                $this->redirects->handle($oldUrl, $page->url());
            }

            return $page;
        });
    }

    /** @param array<string, mixed> $data */
    public function post(?Post $post, array $data, ?int $authorId = null): Post
    {
        return DB::transaction(function () use ($post, $data, $authorId): Post {
            $post ??= new Post;
            $oldUrl = $post->exists ? $post->url() : null;
            $data['slug'] = SlugGenerator::unique(filled($data['slug'] ?? null) ? (string) $data['slug'] : (string) $data['title'], Post::class, $post->id);
            $data['body'] = HtmlSanitizer::clean($data['body'] ?? null);
            $data['excerpt'] = isset($data['excerpt']) ? mb_substr(strip_tags((string) $data['excerpt']), 0, 400) : null;
            $tags = array_key_exists('tags', $data) ? (array) $data['tags'] : null; // null = etiketlere dokunma
            unset($data['tags']);
            $post->fill($data);
            $post->forceFill(['reading_minutes' => max(1, (int) ceil(str_word_count(strip_tags((string) $data['body'])) / 200))]);
            if (! $post->exists) {
                $post->forceFill(['author_id' => $authorId]);
            }
            $post->save();

            if ($tags !== null) {
                $post->tags()->sync($this->tagIds($tags));
            }

            if ($oldUrl !== null) {
                $this->redirects->handle($oldUrl, $post->url());
            }

            return $post;
        });
    }

    public const int MAX_TAGS = 10;

    /**
     * Serbest metin etiketler → kimlik listesi. Aynı slug'a düşen yazımlar ("Kehribar", "kehribar ") tek etikette birleşir.
     *
     * @param  array<int, mixed>  $names
     * @return list<int>
     */
    private function tagIds(array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $name = mb_substr(trim(strip_tags((string) $name)), 0, 40);
            $slug = SlugGenerator::slugify($name);
            if ($name === '' || $slug === '' || isset($ids[$slug])) {
                continue;
            }
            $ids[$slug] = (PostTag::query()->where('slug', $slug)->first() ?? PostTag::query()->create(['name' => $name, 'slug' => $slug]))->id;
            if (count($ids) >= self::MAX_TAGS) {
                break;
            }
        }

        return array_values($ids);
    }
}
