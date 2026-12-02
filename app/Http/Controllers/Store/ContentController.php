<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Content\Actions\NewsletterActions;
use App\Domain\Content\Actions\SubmitContactMessageAction;
use App\Domain\Content\Models\NewsletterSubscriber;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\Post;
use App\Domain\Content\Models\PostCategory;
use App\Domain\Content\Models\PostTag;
use App\Domain\Customer\Models\Customer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\ContactRequest;
use App\Http\Requests\Store\NewsletterRequest;
use App\Settings\GeneralSettings;
use App\Settings\MarketingSettings;
use App\Support\Theme\ThemeManager;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sayfalar, blog, iletişim formu ve bülten. Formlarda tuzak alanı (website) doluysa sessizce başarılı görünür. */
class ContentController extends Controller
{
    public function page(string $slug): View
    {
        $page = Page::query()->published()->where('slug', $slug)->firstOrFail();
        $title = (string) $page->getTranslation('title', app()->getLocale());

        $seo = Seo::make((string) ($page->getTranslation('meta_title', app()->getLocale()) ?: $title), $page->getTranslation('meta_description', app()->getLocale()) ?: null);
        $seo->jsonLd = self::breadcrumb([[__('Ana sayfa'), route('store.home')], [$title, $page->url()]]);

        if ($page->template === 'contact') {
            return $this->contactView($seo, $page);
        }

        $template = $page->template !== 'default' ? ['templates.page-'.$page->template] : [];

        return view()->first(ThemeManager::hierarchy([...$template, 'templates.page-'.$page->slug, 'pages.content-page']), ['page' => $page, 'title' => $title, 'seo' => $seo]);
    }

    public function contact(): View
    {
        $page = Page::query()->published()->where('template', 'contact')->first();

        return $this->contactView(Seo::make(__('İletişim')), $page);
    }

    public function submitContact(ContactRequest $request, SubmitContactMessageAction $submit): RedirectResponse
    {
        abort_unless(resolve(MarketingSettings::class)->contact_form_enabled, 404);

        if (! $request->filled('website')) { // tuzak alanı boşsa gerçek ziyaretçi
            $v = $request->validated();
            $submit->handle([
                'name' => (string) $v['name'], 'email' => (string) $v['email'], 'phone' => isset($v['phone']) ? (string) $v['phone'] : null,
                'subject' => (string) $v['subject'], 'message' => (string) $v['message'], 'order_number' => isset($v['order_number']) ? (string) $v['order_number'] : null,
            ], $request->ip());
        }

        return back()->with('contact_ok', __('Mesajınız alındı. En kısa sürede size dönüş yapacağız.'));
    }

    public function blogIndex(Request $request, ?string $category = null): View
    {
        $active = $category !== null ? PostCategory::query()->where('slug', $category)->firstOrFail() : null;
        $posts = Post::query()->published()->with(['category', 'media'])
            ->when($active, fn ($q) => $q->where('post_category_id', $active->id))
            ->orderByDesc('is_featured')->latest('published_at')->paginate(9)->withQueryString();

        $title = $active instanceof PostCategory ? (string) $active->getTranslation('name', app()->getLocale()) : __('Blog');
        $seo = Seo::make($title);
        $seo->noindex = $request->integer('page') > 1 ? false : $seo->noindex;

        return view('theme::pages.blog-index', [
            'posts' => $posts,
            'categories' => PostCategory::query()->whereHas('posts', fn ($q) => $q->published())->orderBy('sort_order')->get(),
            'active' => $active,
            'title' => $title,
            'seo' => $seo,
        ]);
    }

    public function blogTag(Request $request, string $tag): View
    {
        $active = PostTag::query()->where('slug', $tag)->firstOrFail();
        $posts = $active->posts()->published()->with(['category', 'media'])
            ->orderByDesc('is_featured')->latest('published_at')->paginate(9)->withQueryString();
        abort_if($posts->total() === 0, 404);

        $title = __('Etiket: :tag', ['tag' => $active->name]);
        $seo = Seo::make($title);
        $seo->noindex = $seo->noindex || $posts->total() < PostTag::MIN_POSTS_FOR_INDEX; // zayıf içerik

        return view('theme::pages.blog-index', [
            'posts' => $posts,
            'categories' => PostCategory::query()->whereHas('posts', fn ($q) => $q->published())->orderBy('sort_order')->get(),
            'active' => null,
            'title' => $title,
            'seo' => $seo,
        ]);
    }

    public function blogShow(string $slug): View
    {
        $post = Post::query()->published()->with(['category', 'author', 'media', 'tags'])->where('slug', $slug)->firstOrFail();
        $locale = app()->getLocale();
        $title = (string) $post->getTranslation('title', $locale);
        $cover = $post->getFirstMediaUrl('cover');

        $seo = Seo::make((string) ($post->getTranslation('meta_title', $locale) ?: $title), $post->getTranslation('meta_description', $locale) ?: ($post->getTranslation('excerpt', $locale) ?: null));
        $seo->type = 'article';
        $seo->image = $cover ?: $seo->image;
        $seo->jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => mb_substr($title, 0, 110),
            'datePublished' => $post->published_at?->toAtomString(),
            'dateModified' => $post->updated_at?->toAtomString(),
            'image' => $cover ?: null,
            'author' => ['@type' => 'Organization', 'name' => store()->name()],
            'publisher' => ['@type' => 'Organization', 'name' => store()->name()],
            'mainEntityOfPage' => $post->url(),
        ];

        $category = $post->category?->slug;

        return view()->first(ThemeManager::hierarchy([...($category !== null ? ['templates.post-'.$category] : []), 'pages.blog-post']), [
            'post' => $post,
            'title' => $title,
            'related' => Post::query()->published()->whereKeyNot($post->id)->where('post_category_id', $post->post_category_id)->latest('published_at')->limit(3)->get(),
            'seo' => $seo,
        ]);
    }

    public function subscribe(NewsletterRequest $request, NewsletterActions $newsletter): RedirectResponse
    {
        abort_unless(resolve(MarketingSettings::class)->newsletter_enabled, 404);

        if (! $request->filled('website')) {
            $customer = auth('customer')->user();
            $newsletter->subscribe((string) $request->validated('email'), $customer instanceof Customer ? $customer->id : null, 'footer', $request->ip());
        }

        // Her durumda aynı yanıt (listede olup olmadığı sızmaz).
        return back()->with('newsletter_ok', __('Teşekkürler! Aboneliğinizi onaylamanız için e-posta gönderdik.'));
    }

    public function confirmNewsletter(NewsletterActions $newsletter, NewsletterSubscriber $subscriber): View
    {
        $newsletter->confirm($subscriber);

        return $this->notice(__('Aboneliğiniz onaylandı'), __('Kampanya ve yeniliklerden ilk siz haberdar olacaksınız.'));
    }

    public function unsubscribe(NewsletterActions $newsletter, NewsletterSubscriber $subscriber): View
    {
        $newsletter->unsubscribe($subscriber);

        return $this->notice(__('Abonelikten çıktınız'), __('Artık bülten e-postası almayacaksınız.'));
    }

    private function contactView(Seo $seo, ?Page $page): View
    {
        return view('theme::pages.contact', [
            'page' => $page,
            'general' => resolve(GeneralSettings::class),
            'enabled' => resolve(MarketingSettings::class)->contact_form_enabled,
            'seo' => $seo,
        ]);
    }

    private function notice(string $title, string $text): View
    {
        $seo = Seo::make($title);
        $seo->noindex = true;

        return view('theme::pages.notice', ['title' => $title, 'text' => $text, 'seo' => $seo]);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $items
     * @return array<string, mixed>
     */
    public static function breadcrumb(array $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $i, int $k): array => ['@type' => 'ListItem', 'position' => $k + 1, 'name' => $i[0], 'item' => $i[1]], $items, array_keys($items)),
        ];
    }
}
