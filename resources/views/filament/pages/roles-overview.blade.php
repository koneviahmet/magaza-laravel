<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="description">
            Roller ve yetkiler kodda tanımlıdır (<code>app/Support/Auth</code>). Süper Admin tüm yetkilere sahiptir.
        </x-slot>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-white/10">
                        <th class="py-2 pe-4 text-start font-medium">Yetki</th>
                        @foreach ($roles as $role)
                            <th class="px-3 py-2 text-center font-medium">{{ $role->label() }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permissions as $permission)
                        <tr class="border-b border-gray-100 dark:border-white/5">
                            <td class="py-2 pe-4">{{ $permission->label() }}</td>
                            @foreach ($roles as $role)
                                @php($has = $role === \App\Support\Auth\Roles::SuperAdmin || in_array($permission, $role->permissions(), true))
                                <td class="px-3 py-2 text-center">
                                    @if ($has)
                                        <x-filament::icon icon="heroicon-m-check" class="mx-auto size-5 text-success-600" />
                                    @else
                                        <span class="text-gray-300 dark:text-gray-600">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
