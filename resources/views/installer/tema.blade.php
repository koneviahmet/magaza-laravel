@extends('installer.layout')

@section('content')
<form method="post" action="{{ route('installer.save', 'tema') }}" class="space-y-6">
    @csrf
    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="sr-only">Tema</legend>
        @foreach ($themes as $theme)
            @php($colors = $theme->settingGroups()['colors']['fields'] ?? [])
            <label class="i-card flex cursor-pointer gap-4 has-[:checked]:border-stone-900 has-[:checked]:ring-2 has-[:checked]:ring-stone-900/20">
                <input type="radio" name="theme" value="{{ $theme->slug }}" @checked(old('theme', $selected) === $theme->slug) class="mt-1 size-4">
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">{{ $theme->name }} <span class="text-xs font-normal text-stone-500">v{{ $theme->version }}</span></span>
                    <span class="mt-1 block text-sm text-stone-600">{{ $theme->description() }}</span>
                    @if ($colors !== [])
                        <span class="mt-3 flex gap-1" aria-hidden="true">
                            @foreach (array_slice($colors, 0, 5) as $field)
                                @if (is_string($field['default'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $field['default']))
                                    <span class="size-5 rounded-full border border-stone-200" style="background-color: {{ $field['default'] }}"></span>
                                @endif
                            @endforeach
                        </span>
                    @endif
                </span>
            </label>
        @endforeach
    </fieldset>
    <p class="text-sm text-stone-600">Renk, logo ve ana sayfa bölümleri kurulumdan sonra panelden değiştirilir; tema da istenince değişir.</p>
    <button class="i-btn">Kaydet ve devam</button>
</form>
@endsection
