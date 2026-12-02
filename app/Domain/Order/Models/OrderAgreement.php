<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Siparişe bağlı sözleşme metni (ön bilgilendirme, mesafeli satış) — değiştirilemez; hash ile kanıtlanır.
 *
 * @property string $type
 * @property string $title
 * @property string $content_html
 * @property string $content_hash
 * @property Carbon $accepted_at
 */
#[Guarded(['*'])]
class OrderAgreement extends Model
{
    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Sipariş sözleşmeleri değiştirilemez.'));
        static::deleting(fn (): never => throw new LogicException('Sipariş sözleşmeleri silinemez.'));
    }

    public function isIntact(): bool
    {
        return hash_equals($this->content_hash, hash('sha256', $this->content_html));
    }
}
