<x-filament-panels::page>
    @if (! \App\Filament\Clusters\Settings\Pages\ManageThemes::uploadAllowed())
        <p class="text-sm text-gray-500">Zip ile tema yükleme kapalı. Açmak için sunucuda <code>THEMES_ALLOW_UPLOAD=true</code> (yalnızca Süper Admin; güvenlik notu: docs/THEMES.md).</p>
    @endif
    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($this->getThemes() as $theme)
            @php($colors = array_slice($theme->settingGroups()['colors']['fields'] ?? [], 0, 5))
            <x-filament::section>
                <x-slot name="heading">{{ $theme->name }} <span class="text-xs font-normal text-gray-500">v{{ $theme->version }}</span></x-slot>
                <x-slot name="description">
                    {{ $theme->installed ? 'Kurulu tema' : 'Çekirdek tema' }}@if ($theme->parent) · üst: {{ $theme->parent }}@endif
                    @if ($this->activeSlug() === $theme->slug) · <strong class="text-primary-600">Etkin</strong>@endif
                </x-slot>
                <p class="text-sm">{{ $theme->description() }}</p>
                @if ($colors !== [])
                    <div class="mt-3 flex gap-1" aria-hidden="true">
                        @foreach ($colors as $f)
                            @if (is_string($f['default'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $f['default']))<span class="size-5 rounded-full border" style="background-color: {{ $f['default'] }}"></span>@endif
                        @endforeach
                    </div>
                @endif
                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($this->activeSlug() !== $theme->slug){{ ($this->activateAction)(['theme' => $theme->slug]) }}@endif
                    {{ ($this->previewAction)(['theme' => $theme->slug]) }}
                    {{ ($this->childAction)(['theme' => $theme->slug]) }}
                    {{ ($this->packageAction)(['theme' => $theme->slug]) }}
                    {{ ($this->exportAction)(['theme' => $theme->slug]) }}
                    {{ ($this->importAction)(['theme' => $theme->slug]) }}
                    @if ($theme->installed && $this->activeSlug() !== $theme->slug){{ ($this->deleteAction)(['theme' => $theme->slug]) }}@endif
                </div>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
