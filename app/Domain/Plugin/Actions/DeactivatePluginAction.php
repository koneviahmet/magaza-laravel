<?php

declare(strict_types=1);

namespace App\Domain\Plugin\Actions;

use App\Models\User;
use App\Settings\PluginSettings;
use App\Support\Plugins\PluginManager;
use InvalidArgumentException;
use Throwable;

/** Eklentiyi devre dışı bırakır (Faz 22.2). Veri silinmez; ona bağlı etkin eklenti varsa reddedilir. */
final readonly class DeactivatePluginAction
{
    public function __construct(private PluginManager $plugins) {}

    public function handle(string $slug, ?User $user = null): void
    {
        $dependents = $this->plugins->dependents($slug);
        if ($dependents !== []) {
            throw new InvalidArgumentException('Önce buna bağlı eklentileri kapatın: '.implode(', ', $dependents));
        }

        $plugin = $this->plugins->loaded()[$slug] ?? null;
        try {
            $plugin?->deactivate();
        } catch (Throwable $e) {
            report($e); // kapatma yine de sürer
        }

        $settings = resolve(PluginSettings::class);
        $failed = $settings->failed;
        unset($failed[$slug]);
        $settings->failed = $failed;
        $settings->active = array_values(array_diff($settings->active, [$slug]));
        $settings->save();
        $this->plugins->unload($slug);

        activity('plugin')->causedBy($user)->withProperties(['plugin' => $slug])->log('Eklenti devre dışı bırakıldı');
    }
}
