@extends('theme::layouts.app')

@section('content')
    @hook('home.before')
    {{-- Ana sayfa = "home" bölgesi (Faz 21.5): panelde Görünüm → Bölgeler ve bloklar --}}
    @region('home')
    @hook('home.after')
@endsection
