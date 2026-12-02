<section class="mx-auto max-w-3xl px-4 py-10 text-center sm:px-6">
    <h2 class="font-heading text-2xl font-semibold">{{ $settings['title'] }}</h2>
    @if ($settings['text'])<p class="mt-2 text-muted">{{ $settings['text'] }}</p>@endif
    <form method="post" action="{{ route('store.newsletter.subscribe') }}" class="mx-auto mt-5 max-w-md space-y-2 text-left">
        @csrf
        <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
        <div class="flex gap-2">
            <label for="nl-{{ $index }}" class="sr-only">{{ __('E-posta') }}</label>
            <input id="nl-{{ $index }}" type="email" name="email" required maxlength="190" placeholder="{{ __('E-posta adresiniz') }}" class="min-w-0 flex-1 rounded-button border border-border bg-background px-3 py-2">
            <button class="btn btn-primary">{{ __('Abone ol') }}</button>
        </div>
        <label class="flex items-start gap-2 text-xs text-muted"><input type="checkbox" name="consent" value="1" required class="mt-0.5 size-3.5"> <span>{{ __('Kampanya ve duyurular için ticari elektronik ileti almayı kabul ediyorum.') }}</span></label>
    </form>
</section>
