{{-- Cloudflare Turnstile bot koruması (anahtarlar girildiyse). Betik sayfada bir kez yüklenir. --}}
@if (\App\Support\Security\Turnstile::enabled())
    <div class="cf-turnstile {{ $class ?? '' }}" data-sitekey="{{ config('security.turnstile.site_key') }}" data-theme="light"></div>
    @once
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
    @error('turnstile')<p class="text-xs text-danger">{{ $message }}</p>@enderror
@endif
