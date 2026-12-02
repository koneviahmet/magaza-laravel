<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Promotion\Enums\PromotionType;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Queries\PublicCampaigns;
use App\Http\Controllers\Controller;
use App\View\Data\ProductCard;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;

/** Sitede gösterilen kampanyalar ve koşulları (19.6). Kupon kodları burada gösterilmez. */
class CampaignController extends Controller
{
    public function index(PublicCampaigns $campaigns): View
    {
        return view('theme::pages.campaigns', [
            'campaigns' => $campaigns->all()->map(fn (Promotion $p): array => $this->summary($p))->all(),
            'seo' => Seo::make(__('Kampanyalar')),
        ]);
    }

    public function show(PublicCampaigns $campaigns, string $slug): View
    {
        $promotion = $campaigns->findBySlug($slug) ?? abort(404);
        $products = $campaigns->productsFor($promotion)->with(['media', 'badges', 'defaultVariant'])
            ->orderByDesc('is_featured')->latest('published_at')->paginate(24);

        $locale = app()->getLocale();

        return view('theme::pages.campaign', [
            'campaign' => $this->summary($promotion),
            'scope' => [
                'categories' => Category::query()->whereKey($promotion->category_ids ?? [])->where('is_active', true)->get()
                    ->map(fn (Category $c): array => ['name' => (string) $c->getTranslation('name', $locale), 'url' => route('store.category', $c->slug)])->all(),
                'brands' => Brand::query()->whereKey($promotion->brand_ids ?? [])->where('is_active', true)->get()
                    ->map(fn (Brand $b): array => ['name' => $b->name, 'url' => route('store.brand', $b->slug)])->all(),
            ],
            'products' => $products->through(fn (Product $p): ProductCard => ProductCard::fromProduct($p)),
            'seo' => Seo::make($promotion->label, $promotion->description !== null ? mb_substr($promotion->description, 0, 160) : null),
        ]);
    }

    /** @return array{label: string, url: string, description: string|null, is_coupon: bool, starts_at: string|null, ends_at: string|null, conditions: list<string>} */
    private function summary(Promotion $p): array
    {
        $conditions = [];
        if ($p->min_subtotal !== null) {
            $conditions[] = __(':amount ve üzeri alışverişlerde', ['amount' => $p->min_subtotal->format()]);
        }
        if ($p->min_quantity !== null) {
            $conditions[] = __('Kampanyalı ürünlerden en az :n adet', ['n' => $p->min_quantity]);
        }
        if ($p->first_order_only) {
            $conditions[] = __('Yalnızca ilk siparişte');
        }
        if ($p->exclude_sale_items) {
            $conditions[] = __('Zaten indirimde olan ürünler hariç');
        }
        if ($p->max_discount_amount !== null) {
            $conditions[] = __('En fazla :amount indirim', ['amount' => $p->max_discount_amount->format()]);
        }
        if ($p->type === PromotionType::Coupon) {
            $conditions[] = __('Kupon koduyla geçerlidir');
        }

        return [
            'label' => $p->label,
            'url' => route('store.campaign', (string) $p->slug),
            'description' => $p->description,
            'is_coupon' => $p->type === PromotionType::Coupon,
            'starts_at' => $p->starts_at?->translatedFormat('d F Y H:i'),
            'ends_at' => $p->ends_at?->translatedFormat('d F Y H:i'),
            'conditions' => $conditions,
        ];
    }
}
