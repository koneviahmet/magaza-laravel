<?php

declare(strict_types=1);

namespace App\Domain\Plugin\Actions;

use App\Models\User;
use App\Settings\PluginSettings;
use App\Support\Blocks\BlockSanitizer;
use App\Support\Plugins\PluginManager;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Eklenti ayarları (Faz 22.3): plugin.json şemasıyla beyaz listeden temizlenir (blok alanlarıyla aynı kurallar).
 * `secret` alanlar şifreli saklanır; boş gönderilirse eski değer korunur. Kayıt değerleri günlüğe yazılmaz.
 */
final readonly class UpdatePluginSettingsAction
{
    public function __construct(private PluginManager $plugins) {}

    /** @param array<string, mixed> $values */
    public function handle(string $slug, array $values, ?User $user = null): void
    {
        $manifest = $this->plugins->repository()->find($slug) ?? throw new InvalidArgumentException("Eklenti bulunamadı: {$slug}");
        $settings = resolve(PluginSettings::class);
        $old = $settings->values[$slug] ?? [];

        $plain = array_filter($manifest->settings, fn (array $f): bool => ($f['type'] ?? 'text') !== 'secret');
        $clean = BlockSanitizer::clean($plain, array_intersect_key($values, $plain));

        foreach (array_diff_key($manifest->settings, $plain) as $key => $field) {
            $new = $values[$key] ?? null;
            if (is_string($new) && $new !== '') {
                $clean[$key] = Crypt::encryptString(mb_substr($new, 0, 500));
            } elseif (isset($old[$key])) {
                $clean[$key] = $old[$key];
            }
        }

        $settings->values = [...$settings->values, $slug => $clean];
        $settings->save();

        activity('plugin')->causedBy($user)->withProperties(['plugin' => $slug, 'keys' => array_keys($clean)])->log('Eklenti ayarları güncellendi');
    }
}
