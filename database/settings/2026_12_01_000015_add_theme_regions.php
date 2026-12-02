<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // tema → bölge → bloklar (Faz 21.5). Var olan ana sayfa bölümleri "home" bölgesine taşınır (layouts korunur).
        $layouts = [];
        if ($this->migrator->exists('theme.layouts')) {
            $this->migrator->update('theme.layouts', function (mixed $value) use (&$layouts): mixed {
                $layouts = is_array($value) ? $value : [];

                return $value;
            });
        }

        $regions = [];
        foreach ($layouts as $slug => $blocks) {
            $regions[(string) $slug]['home'] = array_values(array_map(
                fn (mixed $b): array => ['type' => (string) ($b['type'] ?? ''), 'settings' => (array) ($b['settings'] ?? []), 'visibility' => []],
                array_filter((array) $blocks, is_array(...)),
            ));
        }

        $this->migrator->add('theme.regions', $regions);
    }
};
