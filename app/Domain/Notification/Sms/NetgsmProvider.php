<?php

declare(strict_types=1);

namespace App\Domain\Notification\Sms;

use Illuminate\Support\Facades\Http;

/**
 * Netgsm REST v2 (https://www.netgsm.com.tr/dokuman/#sms-gonderimi, 2026-11-30 tarihinde okundu):
 * POST https://api.netgsm.com.tr/sms/rest/v2/send, HTTP Basic (abone no + API alt kullanıcı şifresi),
 * JSON {msgheader, messages:[{msg, no}], encoding:"TR", iysfilter:"0"|"11", appname}; başarı {code:"00", jobid}.
 * Numara 5xxxxxxxxx biçiminde. iysfilter: 0 = bilgilendirme (İYS sorgusu yok), 11 = bireysele ticari (İYS kontrollü).
 */
final readonly class NetgsmProvider implements SmsProvider
{
    public const string URL = 'https://api.netgsm.com.tr/sms/rest/v2/send';

    private const array ERRORS = [
        '20' => 'Mesaj metni hatalı veya çok uzun',
        '30' => 'Geçersiz kullanıcı adı/şifre, API yetkisi yok veya IP kısıtı',
        '40' => 'Gönderici adı (mesaj başlığı) tanımlı değil',
        '50' => 'Hesapla İYS kontrollü gönderim yapılamıyor',
        '51' => 'İYS marka bilgisi tanımlı değil',
        '70' => 'Hatalı/eksik parametre',
        '80' => 'Gönderim sınırı aşıldı',
        '85' => 'Mükerrer gönderim sınırı aşıldı',
    ];

    public function __construct(private string $username, private string $password, private string $header) {}

    public function send(string $phone, string $message, bool $commercial = false): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        $number = str_starts_with($digits, '90') && strlen($digits) === 12 ? substr($digits, 2) : $digits;

        if (! preg_match('/^5\d{9}$/', $number)) {
            throw new SmsException('Geçersiz cep telefonu numarası.');
        }

        $response = Http::withBasicAuth($this->username, $this->password)->acceptJson()->timeout(15)
            ->post(self::URL, [
                'msgheader' => $this->header,
                'messages' => [['msg' => $message, 'no' => $number]],
                'encoding' => 'TR',
                'iysfilter' => $commercial ? '11' : '0',
                'appname' => 'tesbih-store',
            ]);

        $code = (string) $response->json('code');
        if (! $response->successful() || $code !== '00' || ! is_string($response->json('jobid'))) {
            throw new SmsException('Netgsm: '.(self::ERRORS[$code] ?? 'beklenmeyen yanıt (HTTP '.$response->status().', kod '.$code.')'));
        }

        return $response->json('jobid');
    }
}
