<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ReviewStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductReview;
use App\Models\User;
use App\Settings\CatalogSettings;

/** Yorum gönderme ve moderasyon. Metinler düz metne indirgenir (HTML kabul edilmez). */
final class ReviewActions
{
    /** @param array{author_name: string, author_email?: string|null, rating: int, title?: string|null, body: string, customer_id?: int|null} $data */
    public function submit(Product $product, array $data): ProductReview
    {
        $requiresApproval = resolve(CatalogSettings::class)->reviews_require_approval;

        return $product->reviews()->create([
            'customer_id' => $data['customer_id'] ?? null,
            'author_name' => $this->plain($data['author_name'], 80),
            'author_email' => $data['author_email'] ?? null,
            'rating' => max(1, min(5, (int) $data['rating'])),
            'title' => isset($data['title']) ? $this->plain($data['title'], 120) : null,
            'body' => $this->plain($data['body'], 5000),
            'locale' => app()->getLocale(),
            'status' => $requiresApproval ? ReviewStatus::Pending : ReviewStatus::Approved,
        ]);
    }

    public function moderate(ProductReview $review, ReviewStatus $status, User $moderator, ?string $reply = null): ProductReview
    {
        $review->loadMissing('product');

        $review->forceFill([
            'status' => $status,
            'reply' => $reply !== null ? $this->plain($reply, 5000) : $review->reply,
            'moderated_by' => $moderator->getKey(),
            'moderated_at' => now(),
        ])->save();

        resolve(RefreshProductAggregatesAction::class)->handle($review->product);

        return $review;
    }

    private function plain(string $text, int $max): string
    {
        return mb_substr(trim(strip_tags($text)), 0, $max);
    }
}
