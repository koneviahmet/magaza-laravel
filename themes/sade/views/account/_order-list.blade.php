<ul class="mt-3 divide-y divide-border border-y border-border text-sm">
    @foreach ($orders as $order)
        <li>
            <a href="{{ route('store.account.orders.show', $order->number) }}" class="flex flex-wrap items-center justify-between gap-3 py-4 hover:bg-surface sm:px-2">
                <span><span class="font-medium">{{ $order->number }}</span> <span class="text-muted">· {{ $order->placed_at->timezone(config('app.timezone'))->format('d.m.Y') }}</span></span>
                <span class="rounded-button bg-accent-soft px-2 py-0.5 text-xs text-accent">{{ $order->status->getLabel() }}</span>
                <span class="font-medium">{{ $order->grand_total->format() }}</span>
            </a>
        </li>
    @endforeach
</ul>
