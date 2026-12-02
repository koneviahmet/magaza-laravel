@foreach (['cart_status' => 'border-success text-success', 'cart_error' => 'border-danger text-danger', 'checkout_error' => 'border-danger text-danger'] as $key => $classes)
    @if (session($key))
        <div role="{{ str_contains($key, 'error') ? 'alert' : 'status' }}" class="mb-6 rounded-card border bg-surface px-4 py-3 text-sm {{ $classes }}">{{ session($key) }}</div>
    @endif
@endforeach
