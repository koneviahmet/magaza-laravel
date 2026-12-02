<x-filament-panels::page>
    @if ($this->safeMode())
        <x-filament::section>
            <p class="text-sm font-medium text-danger-600">Güvenli mod açık (<code>PLUGINS_SAFE_MODE=true</code>): hiçbir eklenti yüklenmiyor. Sorunu giderince kapatın.</p>
        </x-filament::section>
    @endif
    @if (! \App\Filament\Clusters\Settings\Pages\ManagePlugins::uploadAllowed())
        <p class="text-sm text-gray-500">Zip ile eklenti yükleme kapalı. Açmak için sunucuda <code>PLUGINS_ALLOW_UPLOAD=true</code> (yalnızca Süper Admin; eklentiler tam yetkili koddur — docs/PLUGINS.md).</p>
    @endif

    @php($plugins = $this->getPlugins())
    @if ($plugins === [] && $this->getInvalid() === [])
        <x-filament::section>
            <p class="text-sm">Henüz eklenti yok. <code>php artisan make:plugin ad</code> ile başlayın ya da <code>plugins/</code> klasörüne ekleyin.</p>
        </x-filament::section>
    @endif

    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($plugins as $item)
            @php($m = $item['manifest'])
            <x-filament::section>
                <x-slot name="heading">{{ $m->name }} <span class="text-xs font-normal text-gray-500">v{{ $m->version }}</span></x-slot>
                <x-slot name="description">
                    {{ $m->installed ? 'Kurulu eklenti' : 'Depo içi' }}@if ($m->author !== '') · {{ $m->author }}@endif ·
                    @switch($item['status'])
                        @case('active') <strong class="text-success-600">Etkin</strong> @break
                        @case('failed') <strong class="text-danger-600">Hata nedeniyle kapatıldı</strong> @break
                        @case('incompatible') <strong class="text-warning-600">Uyumsuz</strong> @break
                        @default <span>Devre dışı</span>
                    @endswitch
                </x-slot>
                <p class="text-sm">{{ $m->description }}</p>
                @if ($item['failure'])
                    <p class="mt-2 text-xs text-danger-600">{{ $item['failure']['message'] }} <span class="text-gray-500">({{ \Illuminate\Support\Carbon::parse($item['failure']['at'])->diffForHumans() }})</span></p>
                @elseif ($item['problem'] && $item['status'] !== 'active')
                    <p class="mt-2 text-xs text-warning-600">{{ $item['problem'] }}</p>
                @endif
                @if ($m->requiresPlugins !== [])
                    <p class="mt-2 text-xs text-gray-500">Gerekli: {{ collect($m->requiresPlugins)->map(fn ($c, $s) => "{$s} {$c}")->implode(', ') }}</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($item['status'] === 'active')
                        {{ ($this->deactivateAction)(['plugin' => $m->slug]) }}
                    @elseif (! $this->safeMode())
                        {{ ($this->activateAction)(['plugin' => $m->slug]) }}
                    @endif
                    @if ($m->settings !== []){{ ($this->settingsAction)(['plugin' => $m->slug]) }}@endif
                    @if ($item['status'] !== 'active'){{ ($this->uninstallAction)(['plugin' => $m->slug]) }}@endif
                </div>
            </x-filament::section>
        @endforeach

        @foreach ($this->getInvalid() as $slug => $error)
            <x-filament::section>
                <x-slot name="heading">{{ $slug }}</x-slot>
                <x-slot name="description"><strong class="text-danger-600">Geçersiz plugin.json</strong></x-slot>
                <p class="text-xs">{{ $error }}</p>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
