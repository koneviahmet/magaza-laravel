<?php

declare(strict_types=1);

namespace App\Domain\Notification\Support;

use App\Settings\NotificationSettings;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;

/**
 * Panelden düzenlenebilen e-posta metinleri: konu, giriş ve kapanış paragrafı (Faz 19.8).
 *
 * - Yalnızca düz metin; HTML/Markdown etkisizleştirilir (yönetici ya da müşteri verisi biçim/bağlantı enjekte edemez).
 * - Yer tutucular {ad} biçiminde ve bildirime göre beyaz listede; bilinmeyen yer tutucu kaydedilemez.
 * - Boş alan = koddaki varsayılan metin. Sipariş tablosu, banka bilgileri, düğmeler gibi işlemsel içerik değiştirilemez.
 */
final class NotificationTemplates
{
    public const int SUBJECT_MAX = 150;

    public const int TEXT_MAX = 1000;

    /** @var array<string, string> Yer tutucu => açıklama */
    public const array PLACEHOLDERS = [
        'magaza' => 'Mağaza adı',
        'ad' => 'Müşterinin adı',
        'siparis_no' => 'Sipariş numarası',
        'tutar' => 'Sipariş toplamı',
        'kargo_firmasi' => 'Kargo firması',
        'takip_no' => 'Kargo takip numarası',
        'urun' => 'Ürün adı',
        'iade_no' => 'İade talebi numarası',
        'iade_durumu' => 'İade talebinin durumu',
    ];

    /** @var array<string, array{label: string, placeholders: list<string>}> Düzenlenebilen bildirimler */
    public const array CATALOG = [
        'order.placed' => ['label' => 'Sipariş alındı', 'placeholders' => ['magaza', 'ad', 'siparis_no', 'tutar']],
        'order.payment_received' => ['label' => 'Ödeme alındı', 'placeholders' => ['magaza', 'ad', 'siparis_no', 'tutar']],
        'order.shipped' => ['label' => 'Kargoya verildi', 'placeholders' => ['magaza', 'ad', 'siparis_no', 'tutar', 'kargo_firmasi', 'takip_no']],
        'order.delivered' => ['label' => 'Teslim edildi', 'placeholders' => ['magaza', 'ad', 'siparis_no', 'tutar']],
        'order.cancelled' => ['label' => 'İptal edildi', 'placeholders' => ['magaza', 'ad', 'siparis_no', 'tutar']],
        'order.return' => ['label' => 'İade talebi güncellemesi', 'placeholders' => ['magaza', 'ad', 'siparis_no', 'iade_no', 'iade_durumu']],
        'stock.available' => ['label' => 'Stok geldi', 'placeholders' => ['magaza', 'urun']],
        'cart.abandoned' => ['label' => 'Terk edilmiş sepet', 'placeholders' => ['magaza']],
    ];

    /**
     * Kayıtlı metinleri e-postaya uygular. Konu tamamen değişir; giriş en üste, kapanış düğme sonrasına eklenir.
     *
     * @param  array<string, string>  $vars
     */
    public function apply(string $code, MailMessage $mail, array $vars): MailMessage
    {
        $template = $this->for($code);
        if ($template === []) {
            return $mail;
        }

        $vars['magaza'] ??= store()->name();

        if (filled($template['subject'] ?? null)) {
            $mail->subject(self::oneLine($this->render((string) $template['subject'], $vars)));
        }
        if (filled($template['intro'] ?? null)) {
            array_unshift($mail->introLines, $this->escapeMarkdown($this->render((string) $template['intro'], $vars)));
        }
        if (filled($template['outro'] ?? null)) {
            $mail->outroLines[] = $this->escapeMarkdown($this->render((string) $template['outro'], $vars));
        }

        return $mail;
    }

    /** @return array{subject?: string|null, intro?: string|null, outro?: string|null} */
    public function for(string $code): array
    {
        if (! array_key_exists($code, self::CATALOG)) {
            return [];
        }

        return array_filter(resolve(NotificationSettings::class)->templates[$code] ?? [], filled(...));
    }

    /**
     * Panel kaydı öncesi doğrulama + temizlik. Hata: alan yolu => mesaj.
     *
     * @param  array<string, mixed>  $templates
     * @return array<string, array{subject: string|null, intro: string|null, outro: string|null}>
     *
     * @throws InvalidArgumentException
     */
    public static function sanitize(array $templates): array
    {
        $clean = [];

        foreach (self::CATALOG as $code => $def) {
            $row = (array) ($templates[$code] ?? []);
            $out = ['subject' => null, 'intro' => null, 'outro' => null];
            foreach (['subject' => self::SUBJECT_MAX, 'intro' => self::TEXT_MAX, 'outro' => self::TEXT_MAX] as $field => $max) {
                $value = trim(strip_tags((string) ($row[$field] ?? '')));
                if (mb_strlen($value) > $max) {
                    throw new InvalidArgumentException("{$code}.{$field}|En fazla {$max} karakter.");
                }
                preg_match_all('/\{([a-z_]+)\}/', $value, $m);
                $unknown = array_diff($m[1], $def['placeholders']);
                if ($unknown !== []) {
                    throw new InvalidArgumentException("{$code}.{$field}|Bu bildirimde kullanılamayan yer tutucu: {".implode('}, {', $unknown).'}');
                }
                $out[$field] = $value === '' ? null : ($field === 'subject' ? self::oneLine($value) : $value);
            }
            if (array_filter($out) !== []) {
                $clean[$code] = $out;
            }
        }

        return $clean;
    }

    /** @param array<string, string> $vars */
    public function render(string $text, array $vars): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', fn (array $m): string => array_key_exists($m[1], $vars) ? strip_tags($vars[$m[1]]) : '', $text);
    }

    private static function oneLine(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $text)), 0, self::SUBJECT_MAX);
    }

    /** Markdown biçim karakterleri ve bağlantı/HTML etkisizleştirilir; paragraf sonları korunur. */
    private function escapeMarkdown(string $text): string
    {
        return addcslashes(strip_tags($text), '|*_`[]<>#\\!');
    }
}
