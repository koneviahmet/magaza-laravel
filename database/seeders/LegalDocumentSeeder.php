<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Legal\Enums\LegalDocumentType;
use App\Domain\Order\Models\LegalDocumentVersion;
use Illuminate\Database\Seeder;

/**
 * Yasal metin İSKELETLERİ — taslak (yayınlanmamış) ve içerik hukukçu tarafından girilecek.
 * Yazılım hukuki metin üretmez; yayınlanmamış metinler mağazada görünmez.
 */
class LegalDocumentSeeder extends Seeder
{
    public function run(): void
    {
        $skeletons = [
            LegalDocumentType::PrivacyNotice->value => ['KVKK Aydınlatma Metni', ['Veri sorumlusu', 'İşlenen kişisel veriler', 'İşleme amaçları ve hukuki sebepler', 'Aktarım (yurt içi / yurt dışı)', 'Toplama yöntemi', 'Haklarınız (KVKK md. 11) ve başvuru']],
            LegalDocumentType::CookiePolicy->value => ['Çerez Politikası', ['Çerez nedir', 'Kullandığımız çerezler (zorunlu / analitik / pazarlama)', 'Tercihlerinizi nasıl değiştirirsiniz']],
            LegalDocumentType::ReturnPolicy->value => ['İptal ve İade Koşulları', ['Cayma hakkı', 'İade süreci ve kargo', 'Cayma hakkının kullanılamayacağı durumlar', 'Para iadesi']],
            LegalDocumentType::TermsOfUse->value => ['Kullanım Koşulları', ['Taraflar', 'Kullanım kuralları', 'Fikri mülkiyet', 'Uyuşmazlık']],
            LegalDocumentType::CommercialMessageConsent->value => ['Ticari Elektronik İleti Onay Metni', ['Onayın kapsamı (e-posta / SMS)', 'Ret hakkı ve nasıl kullanılır']],
        ];

        foreach ($skeletons as $type => [$title, $headings]) {
            if (LegalDocumentVersion::query()->where('type', $type)->exists()) {
                continue;
            }

            $body = '<p><strong>Bu metin hukukçu tarafından hazırlanmalıdır. Taslak — yayınlamadan önce doldurun.</strong></p>'
                .implode('', array_map(fn (string $h): string => "<h2>{$h}</h2><p>…</p>", $headings));

            LegalDocumentVersion::query()->create(['type' => $type, 'locale' => 'tr', 'version' => 1, 'title' => $title, 'body_template' => $body, 'published_at' => null]);
        }
    }
}
