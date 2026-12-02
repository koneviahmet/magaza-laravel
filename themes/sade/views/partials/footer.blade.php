@php
    $general = app(\App\Settings\GeneralSettings::class);
    $marketing = app(\App\Settings\MarketingSettings::class);
    $footerMenu = theme_menu('footer') ?? [];
@endphp
<footer class="mt-16 border-t border-border bg-surface">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-4">
        <div>
            <p class="font-heading text-lg font-semibold">{{ store()->name() }}</p>
            @if (store()->tagline())<p class="mt-2 text-sm text-muted">{{ store()->tagline() }}</p>@endif
            @if ($general->social_links !== [])
                <ul class="mt-4 flex flex-wrap gap-3 text-sm text-muted">
                    @foreach ($general->social_links as $platform => $url)
                        <li><a href="{{ $url }}" rel="noopener" target="_blank" class="capitalize hover:text-foreground">{{ $platform }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Panelden yönetilen alt menü: üst seviye = sütun başlığı, alt öğeler = bağlantılar --}}
        @forelse ($footerMenu as $column)
            <div class="text-sm">
                @if ($column['children'] !== [])
                    <p class="font-semibold">{{ $column['name'] }}</p>
                    <ul class="mt-2 space-y-1 text-muted">
                        @foreach ($column['children'] as $link)
                            <li><a href="{{ $link['url'] }}" @if ($link['new_tab']) target="_blank" rel="noopener" @endif class="hover:text-foreground">{{ $link['name'] }}</a></li>
                        @endforeach
                    </ul>
                @else
                    <a href="{{ $column['url'] }}" class="font-semibold hover:underline">{{ $column['name'] }}</a>
                @endif
            </div>
        @empty
            <div class="text-sm">
                <p class="font-semibold">{{ __('Yardım') }}</p>
                <ul class="mt-2 space-y-1 text-muted">
                    <li><a href="{{ route('store.contact') }}" class="hover:text-foreground">{{ __('İletişim') }}</a></li>
                    <li><a href="{{ route('store.order.lookup') }}" class="hover:text-foreground">{{ __('Sipariş takibi') }}</a></li>
                    <li><a href="{{ route('store.blog.index') }}" class="hover:text-foreground">{{ __('Blog') }}</a></li>
                    @if (resolve(\App\Domain\Promotion\Queries\PublicCampaigns::class)->exists())
                        <li><a href="{{ route('store.campaigns') }}" class="hover:text-foreground">{{ __('Kampanyalar') }}</a></li>
                    @endif
                </ul>
            </div>
            <div class="text-sm">
                <p class="font-semibold">{{ __('İletişim') }}</p>
                <ul class="mt-2 space-y-1 text-muted">
                    @if ($general->phone)<li><a href="tel:{{ preg_replace('/\s+/', '', $general->phone) }}" class="hover:text-foreground">{{ $general->phone }}</a></li>@endif
                    @if ($general->email)<li><a href="mailto:{{ $general->email }}" class="hover:text-foreground">{{ $general->email }}</a></li>@endif
                    @if ($general->address)<li>{{ $general->address }}</li>@endif
                </ul>
            </div>
        @endforelse

        @if ($marketing->newsletter_enabled)
            <div class="text-sm md:col-start-4">
                <p class="font-semibold">{{ __('Bülten') }}</p>
                <p class="mt-2 text-muted">{{ __('Yeni koleksiyon ve kampanyalardan haberdar olun.') }}</p>
                @if (session('newsletter_ok'))
                    <p role="status" class="mt-3 text-success">{{ session('newsletter_ok') }}</p>
                @else
                    <form method="post" action="{{ route('store.newsletter.subscribe') }}" class="mt-3 space-y-2">
                        @csrf
                        <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
                        <div class="flex gap-2">
                            <label for="newsletter-email" class="sr-only">{{ __('E-posta') }}</label>
                            <input id="newsletter-email" type="email" name="email" required maxlength="190" placeholder="{{ __('E-posta adresiniz') }}"
                                   class="min-w-0 flex-1 rounded-button border border-border bg-background px-3 py-2">
                            <button class="btn btn-primary">{{ __('Abone ol') }}</button>
                        </div>
                        <label class="flex items-start gap-2 text-xs text-muted">
                            <input type="checkbox" name="consent" value="1" required class="mt-0.5 size-3.5 accent-[var(--color-primary)]">
                            <span>{{ __('Kampanya ve duyurular için ticari elektronik ileti almayı kabul ediyorum.') }}</span>
                        </label>
                        @error('email')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                        @include('theme::partials.turnstile')
                    </form>
                @endif
            </div>
        @endif
    </div>
    @php
        $legal = app(\App\Settings\LegalSettings::class);
        $legalLinks = collect(\App\Domain\Legal\Enums\LegalDocumentType::cases())
            ->filter(fn ($t) => $t->slug() && $t !== \App\Domain\Legal\Enums\LegalDocumentType::CommercialMessageConsent && \App\Domain\Legal\Actions\LegalDocumentActions::current($t))
            ->map(fn ($t) => ['url' => route('store.legal', $t->slug()), 'name' => \App\Domain\Legal\Actions\LegalDocumentActions::current($t)->title]);
    @endphp
    <div class="border-t border-border px-4 py-4 text-xs text-muted">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 sm:px-2 lg:flex-row lg:items-start lg:justify-between">
            <ul class="flex flex-wrap gap-x-4 gap-y-1">
                @foreach ($legalLinks as $link)<li><a href="{{ $link['url'] }}" class="hover:text-foreground">{{ $link['name'] }}</a></li>@endforeach
                <li><a href="{{ route('store.dsr') }}" class="hover:text-foreground">{{ __('KVKK başvurusu') }}</a></li>
                <li><button type="button" x-data @click="$dispatch('open-cookie-settings')" class="hover:text-foreground">{{ __('Çerez ayarları') }}</button></li>
            </ul>
            {{-- Elektronik ticarette tanıtıcı bilgiler (satıcı) --}}
            @if ($legal->show_seller_info_in_footer && $legal->company_title)
                <p class="lg:text-right">
                    {{ $legal->company_title }}@if ($legal->mersis_number) · MERSİS {{ $legal->mersis_number }}@endif
                    @if ($legal->trade_registry_number) · {{ __('Ticaret sicil') }} {{ $legal->trade_registry_number }}@endif
                    @if ($legal->etbis_number) · ETBİS {{ $legal->etbis_number }}@endif
                    @if ($legal->kep_address)<br>KEP: {{ $legal->kep_address }}@endif
                    @if ($legal->address)<br>{{ $legal->address }}@endif
                </p>
            @endif
        </div>
        <p class="mt-3 text-center">© {{ now()->year }} {{ store()->name() }}</p>
    </div>
</footer>
