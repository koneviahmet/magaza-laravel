<?php

declare(strict_types=1);

namespace App\Domain\Notification\Sms;

/** SMS sağlayıcı sözleşmesi. Numara E.164 (+905xxxxxxxxx) gelir; sürücü kendi biçimine çevirir. */
interface SmsProvider
{
    /** @return string sağlayıcı mesaj/iş kimliği */
    public function send(string $phone, string $message, bool $commercial = false): string;
}
