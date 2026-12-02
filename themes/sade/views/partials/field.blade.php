{{-- Form alanı: name (nokta gösterimi), label, type, required, autocomplete --}}
@php($id = str_replace('.', '-', $name))
@php($htmlName = preg_replace('/\.([a-z_]+)/', '[$1]', $name))
<div class="{{ $class ?? '' }}">
    <label for="{{ $id }}" class="block text-sm font-medium">{{ $label }} @if ($required ?? false)<span class="text-danger" aria-hidden="true">*</span>@endif</label>
    <input id="{{ $id }}" name="{{ $htmlName }}" type="{{ $type ?? 'text' }}" value="{{ old($name, $value ?? '') }}"
        @if ($required ?? false) required @endif @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
        @isset($inputmode) inputmode="{{ $inputmode }}" @endisset @isset($maxlength) maxlength="{{ $maxlength }}" @endisset
        @isset($model) x-model="{{ $model }}" @endisset @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
        class="mt-1 w-full rounded-button border bg-background px-3 py-2 @error($name) border-danger @else border-border @enderror focus:border-foreground focus:outline-none">
    @error($name)<p id="{{ $id }}-error" class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
</div>
