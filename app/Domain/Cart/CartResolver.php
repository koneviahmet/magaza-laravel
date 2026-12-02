<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Cart\Models\Cart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * İstekten aktif sepeti bulur. Çerezde rastgele token, veritabanında yalnızca SHA-256'sı tutulur
 * (veritabanı sızsa bile çerez taklit edilemez). URL'de sepet kimliği yoktur.
 */
final class CartResolver
{
    public const string COOKIE = 'cart_token';

    private const int DAYS = 30;

    private ?Cart $cart = null;

    public function __construct(private readonly Request $request) {}

    /** Var olan aktif sepet (yoksa null — boş sayfa görüntülemek için sepet açılmaz). */
    public function current(): ?Cart
    {
        if ($this->cart instanceof Cart) {
            return $this->cart;
        }

        $token = $this->request->cookie(self::COOKIE);

        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }

        return $this->cart = Cart::query()->where('token_hash', hash('sha256', $token))->where('status', CartStatus::Active)->first();
    }

    /** Aktif sepet; yoksa yeni sepet açar ve çerezi kuyruğa ekler. */
    public function currentOrCreate(): Cart
    {
        if (($cart = $this->current()) instanceof Cart) {
            return $cart;
        }

        $token = Str::random(64);
        $cart = new Cart;
        $cart->forceFill([
            'token_hash' => hash('sha256', $token),
            'currency' => store()->currency()->value,
            'last_activity_at' => now(),
            // id() oturumdaki değere düşer (kullanıcı silinmiş olsa bile); yalnızca gerçekten var olan müşteri bağlanır.
            'customer_id' => auth('customer')->user()?->getAuthIdentifier(),
        ])->save();

        Cookie::queue(Cookie::make(self::COOKIE, $token, self::DAYS * 24 * 60, '/', null, $this->request->isSecure() || app()->isProduction(), true, false, 'lax'));

        return $this->cart = $cart;
    }

    /** E-postadaki imzalı bağlantıyla sepeti bu tarayıcıya bağlar (yeni belirteç; eski çerez geçersiz olur). */
    public function adopt(Cart $cart): void
    {
        $token = Str::random(64);
        $cart->forceFill(['token_hash' => hash('sha256', $token), 'last_activity_at' => now()])->save();
        Cookie::queue(Cookie::make(self::COOKIE, $token, self::DAYS * 24 * 60, '/', null, $this->request->isSecure() || app()->isProduction(), true, false, 'lax'));
        $this->cart = $cart;
    }

    public function forget(): void
    {
        $this->cart = null;
        Cookie::queue(Cookie::forget(self::COOKIE));
    }
}
