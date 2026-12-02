<?php

declare(strict_types=1);

namespace Plugins\Webhook;

use App\Support\Plugins\PluginManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Plugins\Webhook\Models\Delivery;
use Throwable;

/**
 * Tek gönderim. Adres ve anahtar iş çalışırken ayardan okunur (kuyrukta gizli değer taşınmaz).
 * 2xx dışı yanıt ya da ağ hatası: 3 deneme (1 ve 5 dk arayla); her deneme aynı kayda yazılır.
 */
class SendWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param array<string, mixed> $payload */
    public function __construct(public string $uuid, public string $event, public ?string $reference, public array $payload) {}

    public function handle(UrlGuard $guard): void
    {
        $plugins = resolve(PluginManager::class);
        $url = (string) $plugins->setting('webhook', 'url', '');
        $secret = (string) $plugins->setting('webhook', 'secret', '');

        $delivery = Delivery::query()->firstOrNew(['uuid' => $this->uuid], ['event' => $this->event, 'reference' => $this->reference, 'payload' => $this->payload]);
        $delivery->url = mb_substr($url, 0, 500);
        $delivery->attempts++;

        $body = (string) json_encode(['id' => $this->uuid, 'event' => $this->event, 'data' => $this->payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $target = $guard->check($url);
            $pinned = str_contains($target['ip'], ':') ? '['.$target['ip'].']' : $target['ip']; // IPv6 köşeli parantezle
            $response = Http::timeout(5)->connectTimeout(3)
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$pinned}"]]])
                ->withHeaders([
                    'X-Tesbih-Event' => $this->event,
                    'X-Tesbih-Delivery' => $this->uuid,
                    'X-Tesbih-Signature' => 'sha256='.hash_hmac('sha256', $body, $secret),
                    'User-Agent' => 'Tesbih-Webhook/1.0',
                ])
                ->withBody($body, 'application/json')
                ->post($url);

            $delivery->status_code = $response->status();
            $delivery->success = $response->successful();
            $delivery->error = $response->successful() ? null : 'HTTP '.$response->status();
        } catch (Throwable $e) {
            $delivery->success = false;
            $delivery->error = mb_substr($e->getMessage(), 0, 500);
        }

        $delivery->save();

        if (! $delivery->success && $this->attempts() < $this->tries && ! str_contains((string) $delivery->error, 'Webhook adresi')) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }
}
