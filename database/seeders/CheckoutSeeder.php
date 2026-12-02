<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Order\Models\LegalDocumentVersion;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Shipping\Enums\ShippingCalculatorType;
use App\Domain\Shipping\Models\ShippingMethod;
use Illuminate\Database\Seeder;

/**
 * İller, varsayılan kargo yöntemleri ve sözleşme şablon TASLAKLARI. İdempotent.
 * ÖNEMLİ: Sözleşme metinleri örnek taslaktır — yayından önce bir hukukçu tarafından gözden geçirilmelidir (Faz 13).
 */
class CheckoutSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProvincesSeeder::class);

        if (! ShippingMethod::query()->exists()) {
            ShippingMethod::query()->create([
                'name' => ['tr' => 'Standart Kargo'],
                'description' => ['tr' => 'Özenli paketleme ile anlaşmalı kargo firması'],
                'calculator' => ShippingCalculatorType::Flat,
                'config' => ['amount' => 7990],
                'free_over_amount' => 150000, // 1.500 ₺ üzeri ücretsiz
                'estimated_days_min' => 1,
                'estimated_days_max' => 3,
                'sort_order' => 1,
            ]);
            ShippingMethod::query()->create([
                'name' => ['tr' => 'Hızlı Kargo'],
                'description' => ['tr' => 'Ertesi gün teslimat (büyükşehirler)'],
                'calculator' => ShippingCalculatorType::Region,
                'config' => ['default' => 14990, 'provinces' => ['34' => 9990, '6' => 11990, '35' => 11990]],
                'estimated_days_min' => 1,
                'estimated_days_max' => 1,
                'supports_cod' => false,
                'sort_order' => 2,
            ]);
        }

        // Yalnızca yerel: örnek banka hesabı (ISO 13616 örnek IBAN'ı — gerçek hesap değil).
        if (app()->isLocal() && ! BankAccount::query()->exists()) {
            BankAccount::query()->create([
                'bank_name' => 'Örnek Bankası (test)', 'account_holder' => 'Tesbih Mağazası', 'iban' => 'TR330006100519786457841326',
            ]);
        }

        foreach ($this->templates() as $type => [$title, $body]) {
            LegalDocumentVersion::query()->firstOrCreate(
                ['type' => $type, 'locale' => 'tr', 'version' => 1],
                ['title' => $title, 'body_template' => $body, 'published_at' => now()],
            );
        }
    }

    /** @return array<string, array{0: string, 1: string}> */
    private function templates(): array
    {
        $notice = '<p><em>Bu metin örnek taslaktır; yayından önce hukuki olarak gözden geçirilmelidir.</em></p>';

        return [
            'preliminary_information' => ['Ön Bilgilendirme Formu', <<<HTML
<h2>Ön Bilgilendirme Formu</h2>
{$notice}
<h3>1. Satıcı</h3>
<p>Unvan: {{seller.name}}<br>Adres: {{seller.address}}<br>Telefon: {{seller.phone}}<br>E-posta: {{seller.email}}<br>MERSİS: {{seller.mersis}}<br>Vergi: {{seller.tax}}<br>KEP: {{seller.kep}}</p>
<h3>2. Alıcı</h3>
<p>Ad soyad / unvan: {{buyer.name}}<br>Teslimat adresi: {{buyer.address}}<br>Telefon: {{buyer.phone}}<br>E-posta: {{buyer.email}}</p>
<h3>3. Ürünler ve fiyat</h3>
{{order.items_table}}
<p>Ara toplam: {{order.subtotal}}<br>Kargo: {{order.shipping}} ({{order.shipping_method}})<br><strong>Toplam (KDV dahil): {{order.total}}</strong></p>
<h3>4. Ödeme ve teslimat</h3>
<p>Ödeme yöntemi: {{order.payment_method}}. Ürünler, yasal 30 günlük süreyi aşmamak kaydıyla belirtilen kargo süresi içinde teslim edilir.</p>
<h3>5. Cayma hakkı</h3>
<p>Alıcı, ürünü teslim aldığı tarihten itibaren 14 gün içinde herhangi bir gerekçe göstermeden ve cezai şart ödemeden cayma hakkına sahiptir. Cayma bildirimi satıcının iletişim bilgilerine yazılı olarak yapılır.</p>
HTML],
            'distance_sales' => ['Mesafeli Satış Sözleşmesi', <<<HTML
<h2>Mesafeli Satış Sözleşmesi</h2>
{$notice}
<p>Sipariş no: {{order.number}} — Tarih: {{order.date}}</p>
<h3>Madde 1 — Taraflar</h3>
<p><strong>Satıcı:</strong> {{seller.name}}, {{seller.address}}, {{seller.phone}}, {{seller.email}}</p>
<p><strong>Alıcı:</strong> {{buyer.name}}, {{buyer.address}}, {{buyer.phone}}, {{buyer.email}}</p>
<h3>Madde 2 — Konu</h3>
<p>İşbu sözleşmenin konusu, alıcının satıcıya ait internet sitesinden elektronik ortamda siparişini verdiği aşağıda nitelikleri ve satış fiyatı belirtilen ürünlerin satışı ve teslimidir.</p>
{{order.items_table}}
<p><strong>Toplam (KDV dahil): {{order.total}}</strong> — Kargo: {{order.shipping}}</p>
<h3>Madde 3 — Teslimat</h3>
<p>Ürünler alıcının bildirdiği teslimat adresine {{order.shipping_method}} ile gönderilir.</p>
<h3>Madde 4 — Cayma hakkı</h3>
<p>Alıcı, teslimattan itibaren 14 gün içinde cayma hakkını kullanabilir. Cayma halinde ürün bedeli, bildirimin satıcıya ulaşmasından itibaren 14 gün içinde iade edilir.</p>
<h3>Madde 5 — Uyuşmazlık</h3>
<p>Uyuşmazlıklarda, ilgili mevzuatta belirtilen parasal sınırlar dahilinde Tüketici Hakem Heyetleri ve Tüketici Mahkemeleri yetkilidir.</p>
HTML],
        ];
    }
}
