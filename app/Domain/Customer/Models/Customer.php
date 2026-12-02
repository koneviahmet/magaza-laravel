<?php

declare(strict_types=1);

namespace App\Domain\Customer\Models;

use App\Domain\Cart\Models\Cart;
use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Order\Models\Order;
use Database\Factories\CustomerFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Mağaza müşterisi — yönetici kullanıcılarından ayrı tablo ve `customer` guard (K-012, K-048).
 * `status`, `email_verified_at` toplu atanamaz; yalnızca Action'lar değiştirir.
 *
 * @property int $id
 * @property string $uuid
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string|null $phone
 * @property CustomerStatus $status
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $deletion_requested_at
 * @property Carbon|null $marketing_opt_in_at
 */
#[Fillable(['first_name', 'last_name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
#[UseFactory(CustomerFactory::class)]
class Customer extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use MustVerifyEmailTrait;
    use Notifiable;
    use SoftDeletes;
    use TwoFactorAuthenticatable;

    protected $attributes = [
        'status' => 'active', 'phone' => null, 'remember_token' => null, 'email_verified_at' => null, 'marketing_opt_in_at' => null,
        'last_login_at' => null, 'deletion_requested_at' => null, 'anonymized_at' => null,
        'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
    ];

    protected static function booted(): void
    {
        static::creating(function (Customer $customer): void {
            $customer->uuid ??= (string) Str::uuid();
            $customer->email = mb_strtolower(trim($customer->email));
        });
    }

    protected function casts(): array
    {
        return [
            'two_factor_confirmed_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'marketing_opt_in_at' => 'datetime',
            'password' => 'hashed',
            'status' => CustomerStatus::class,
        ];
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    /** @return HasMany<WishlistItem, $this> */
    public function wishlist(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }

    /** @return HasMany<Cart, $this> */
    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function defaultAddress(): ?CustomerAddress
    {
        return $this->addresses()->orderByDesc('is_default')->latest('id')->first();
    }
}
