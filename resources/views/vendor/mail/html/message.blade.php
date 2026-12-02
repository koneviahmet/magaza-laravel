@php
    $general = app(\App\Settings\GeneralSettings::class);
    $mailFooter = app(\App\Settings\NotificationSettings::class)->mail_footer;
@endphp
<x-mail::layout>
{{-- Üst bilgi: mağaza logosu veya adı --}}
<x-slot:header>
<x-mail::header :url="url('/')">
@if ($general->logo_path)
<img src="{{ asset('storage/'.$general->logo_path) }}" class="logo" alt="{{ store()->name() }}">
@else
{{ store()->name() }}
@endif
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Alt bilgi: mağaza iletişim bilgileri --}}
<x-slot:footer>
<x-mail::footer>
{{ store()->name() }}@if ($general->address) · {{ $general->address }}@endif
@if ($general->email || $general->phone)

{{ collect([$general->email, $general->phone])->filter()->implode(' · ') }}
@endif
@if ($mailFooter)

{{ $mailFooter }}
@endif
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
