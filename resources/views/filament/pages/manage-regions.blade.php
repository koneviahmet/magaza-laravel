<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex items-center gap-3">
            <x-filament::button type="submit">Kaydet</x-filament::button>
            <x-filament::link :href="url('/')" target="_blank">Mağazada gör</x-filament::link>
        </div>
    </form>
</x-filament-panels::page>
