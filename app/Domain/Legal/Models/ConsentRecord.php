<?php

declare(strict_types=1);

namespace App\Domain\Legal\Models;

use App\Domain\Customer\Models\Customer;
use App\Domain\Order\Models\LegalDocumentVersion;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Rıza/izin/aydınlatma kaydı — YALNIZCA EKLENİR (ispat). Güncelleme ve silme engellidir;
 * geri çekme yeni bir "withdrawn" kaydıdır.
 *
 * @property string $purpose
 * @property string $action
 * @property string $source
 */
#[Guarded(['*'])]
#[WithoutTimestamps]
class ConsentRecord extends Model
{
    public const array PURPOSES = [
        'privacy_notice' => 'KVKK aydınlatma metni okundu',
        'commercial_email' => 'Ticari ileti (e-posta)',
        'commercial_sms' => 'Ticari ileti (SMS)',
        'cookies_analytics' => 'Analitik çerezler',
        'cookies_marketing' => 'Pazarlama çerezleri',
    ];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Rıza kayıtları değiştirilemez.'));
        static::deleting(fn (): never => throw new LogicException('Rıza kayıtları silinemez.'));
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<LegalDocumentVersion, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocumentVersion::class, 'legal_document_version_id');
    }
}
