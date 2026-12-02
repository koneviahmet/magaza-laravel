<?php

declare(strict_types=1);

namespace App\Domain\Legal\Actions;

use App\Domain\Legal\Enums\LegalDocumentType;
use App\Domain\Legal\Models\ConsentRecord;

/**
 * Rıza/aydınlatma olaylarını gösterilen metin sürümüyle birlikte kaydeder (ispat yükü veri sorumlusundadır).
 * Ticari ileti izinleri İYS'ye bildirilmek üzere "pending" işaretlenir (entegrasyon: ACIK-KARARLAR).
 */
final class ConsentRecorder
{
    public const array DOCUMENT_FOR = [
        'privacy_notice' => LegalDocumentType::PrivacyNotice,
        'commercial_email' => LegalDocumentType::CommercialMessageConsent,
        'commercial_sms' => LegalDocumentType::CommercialMessageConsent,
        'cookies_analytics' => LegalDocumentType::CookiePolicy,
        'cookies_marketing' => LegalDocumentType::CookiePolicy,
    ];

    public function record(string $purpose, string $action, string $source, ?int $customerId = null, ?string $subject = null, ?string $ip = null): ConsentRecord
    {
        $type = self::DOCUMENT_FOR[$purpose] ?? null;
        $commercial = str_starts_with($purpose, 'commercial_') && $action !== 'acknowledged';

        $record = new ConsentRecord;
        $record->forceFill([
            'customer_id' => $customerId,
            'subject_hash' => $subject !== null && $subject !== '' ? hash('sha256', mb_strtolower(trim($subject))) : null,
            'purpose' => $purpose,
            'action' => $action,
            'legal_document_version_id' => $type ? LegalDocumentActions::current($type)?->id : null,
            'source' => mb_substr($source, 0, 24),
            'ip_hash' => $ip !== null ? hash('sha256', $ip.config('app.key')) : null,
            'iys_status' => $commercial ? 'pending' : 'n/a',
            'occurred_at' => now(),
        ])->save();

        return $record;
    }
}
