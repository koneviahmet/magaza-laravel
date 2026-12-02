<?php

declare(strict_types=1);

namespace Plugins\Webhook;

use InvalidArgumentException;

/**
 * SSRF koruması: yalnızca https, yalnızca herkese açık IP'ye çözülen ad. Çözülen IP isteğe sabitlenir
 * (CURLOPT_RESOLVE) — DNS yeniden bağlama (rebinding) ile iç ağa dönülemez. Yönlendirmeler izlenmez.
 */
class UrlGuard
{
    /** @return array{host: string, port: int, ip: string} */
    public function check(string $url): array
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Webhook adresi https:// ile başlamalı (kullanıcı adı/parola içeremez).');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? 443);
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolve($host);
        if ($ips === []) {
            throw new InvalidArgumentException("Webhook adresi çözülemedi: {$host}");
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new InvalidArgumentException('Webhook adresi iç ağa/ayrılmış bir adrese çözülüyor; izin verilmez.');
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    /** @return list<string> */
    protected function resolve(string $host): array
    {
        $v4 = gethostbynamel($host) ?: [];
        $v6 = array_column(dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_values(array_filter([...$v4, ...$v6], is_string(...)));
    }
}
