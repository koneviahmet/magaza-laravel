@if ($items !== [])
    <nav aria-label="{{ __('Sayfa yolu') }}" class="text-sm text-muted">
        <ol class="flex flex-wrap items-center gap-1.5">
            <li><a href="{{ route('store.home') }}" class="hover:text-foreground">{{ __('Ana sayfa') }}</a></li>
            @foreach ($items as $item)
                <li aria-hidden="true">/</li>
                <li>
                    @if ($loop->last)
                        <span aria-current="page" class="text-foreground">{{ $item['name'] }}</span>
                    @else
                        <a href="{{ $item['url'] }}" class="hover:text-foreground">{{ $item['name'] }}</a>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
