<?php

declare(strict_types=1);

namespace App\Domain\Legal\Actions;

use App\Domain\Legal\Enums\LegalDocumentType;
use App\Domain\Order\Models\LegalDocumentVersion;
use App\Models\User;
use App\Support\Html\HtmlSanitizer;
use Illuminate\Support\Facades\DB;

/**
 * Yasal metin sürümleri: taslak oluştur/düzenle → yayınla. Yayınlanan sürüm değişmez (içerik özeti kaydedilir).
 * Yazılım metin içeriği üretmez; içerik hukukçu tarafından girilir.
 */
final class LegalDocumentActions
{
    /** @param array{title: string, body_template: string, summary_of_changes?: string|null} $data */
    public function saveDraft(LegalDocumentType $type, array $data, ?LegalDocumentVersion $draft = null): LegalDocumentVersion
    {
        return DB::transaction(function () use ($type, $data, $draft): LegalDocumentVersion {
            if ($draft instanceof LegalDocumentVersion && $draft->published_at !== null) {
                throw new \LogicException('Yayınlanmış sürüm düzenlenemez.');
            }

            $draft ??= new LegalDocumentVersion([
                'type' => $type->value,
                'locale' => 'tr',
                'version' => (int) LegalDocumentVersion::query()->where('type', $type->value)->where('locale', 'tr')->lockForUpdate()->max('version') + 1,
            ]);

            $draft->fill([
                'title' => mb_substr(strip_tags($data['title']), 0, 160),
                // Yer tutucular ({{seller.name}}) düz metindir; temizleyici bunlara dokunmaz.
                'body_template' => (string) HtmlSanitizer::clean($data['body_template']),
                'summary_of_changes' => isset($data['summary_of_changes']) ? mb_substr(strip_tags((string) $data['summary_of_changes']), 0, 255) : null,
            ])->save();

            return $draft;
        });
    }

    public function publish(LegalDocumentVersion $draft, User $by): LegalDocumentVersion
    {
        if ($draft->published_at !== null) {
            return $draft;
        }

        $draft->forceFill([
            'published_at' => now(),
            'published_by' => $by->getKey(),
            'content_hash' => hash('sha256', $draft->title."\n".$draft->body_template),
        ])->save();

        request()->attributes->remove('legal.current');
        activity('legal')->causedBy($by)->performedOn($draft)->withProperties(['type' => $draft->type, 'version' => $draft->version])->log('Yasal metin yayınlandı');

        return $draft;
    }

    /** Yayındaki son sürüm (istek boyunca önbellekli; alt bilgi her sayfada birkaç tür sorar). */
    public static function current(LegalDocumentType $type): ?LegalDocumentVersion
    {
        $bag = request()->attributes;
        $cache = (array) $bag->get('legal.current', []);

        if (! array_key_exists($type->value, $cache)) {
            $cache[$type->value] = LegalDocumentVersion::latestPublished($type->value, 'tr');
            $bag->set('legal.current', $cache);
        }

        return $cache[$type->value];
    }
}
