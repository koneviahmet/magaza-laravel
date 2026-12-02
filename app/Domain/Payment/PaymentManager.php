<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Drivers\BankTransferGateway;
use App\Domain\Payment\Drivers\CashOnDeliveryGateway;
use App\Domain\Payment\Drivers\FakeCardGateway;
use App\Domain\Payment\Drivers\Iyzico\IyzicoClient;
use App\Domain\Payment\Drivers\Iyzico\IyzicoGateway;
use App\Domain\Payment\Drivers\PayTR\PayTRGateway;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\BankAccount;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Settings\PaymentSettings;

/**
 * Ödeme sürücüleri ve yöntem uygunluğu. Yeni sağlayıcı: extend('iyzico', fn () => new IyzicoGateway(...)).
 */
final class PaymentManager
{
    /** @var array<string, callable(): PaymentGateway> */
    private array $drivers = [];

    public function __construct()
    {
        $this->extend('bank_transfer', fn (): PaymentGateway => new BankTransferGateway);
        $this->extend('cash_on_delivery', fn (): PaymentGateway => new CashOnDeliveryGateway);

        // Gerçek kart sağlayıcıları: anahtarlar panelden girildiğinde kullanılabilir olur.
        $this->extend('iyzico', function (): PaymentGateway {
            $s = resolve(PaymentSettings::class);

            return new IyzicoGateway(
                resolve(IyzicoClient::class),
                $s->iyzico_sandbox,
            );
        });
        $this->extend('paytr', function (): PaymentGateway {
            $s = resolve(PaymentSettings::class);

            return new PayTRGateway((string) $s->paytr_merchant_id, (string) $s->paytr_merchant_key, (string) $s->paytr_merchant_salt, $s->paytr_test_mode, $s->max_installments);
        });

        // Test sağlayıcısı canlı ortamda ASLA kaydedilmez.
        if (! app()->isProduction()) {
            $this->extend('fake', fn (): PaymentGateway => new FakeCardGateway);
        }
    }

    /** @param callable(): PaymentGateway $factory */
    public function extend(string $code, callable $factory): void
    {
        $this->drivers[$code] = $factory;
    }

    public function has(string $code): bool
    {
        return isset($this->drivers[$code]);
    }

    /** Sürücü kayıtlı VE anahtarları girilmiş mi? */
    public function isConfigured(string $code): bool
    {
        $settings = resolve(PaymentSettings::class);

        return $this->has($code) && match ($code) {
            'iyzico' => $settings->iyzicoConfigured(),
            'paytr' => $settings->paytrConfigured(),
            default => true,
        };
    }

    public function driver(string $code): PaymentGateway
    {
        if (! $this->has($code)) {
            throw PaymentException::gatewayNotConfigured($code);
        }

        return ($this->drivers[$code])();
    }

    public function forMethod(PaymentMethod $method): PaymentGateway
    {
        return match ($method) {
            PaymentMethod::Card => $this->driver(resolve(PaymentSettings::class)->card_gateway),
            PaymentMethod::BankTransfer => $this->driver('bank_transfer'),
            PaymentMethod::CashOnDelivery => $this->driver('cash_on_delivery'),
        };
    }

    /**
     * Ödeme adımında gösterilecek yöntemler.
     *
     * @return list<PaymentMethod>
     */
    public function availableMethods(Money $subtotal, ?ShippingMethod $shipping): array
    {
        $settings = resolve(PaymentSettings::class);
        $methods = [];

        foreach (PaymentMethod::cases() as $method) {
            if (! in_array($method->value, $settings->enabled_methods, true)) {
                continue;
            }

            $ok = match ($method) {
                PaymentMethod::Card => $this->isConfigured($settings->card_gateway),
                PaymentMethod::BankTransfer => BankAccount::query()->where('is_active', true)->exists(),
                PaymentMethod::CashOnDelivery => (! $shipping instanceof ShippingMethod || $shipping->supports_cod)
                    && $subtotal->amount >= $settings->cod_min_order_amount
                    && ($settings->cod_max_order_amount === 0 || $subtotal->amount <= $settings->cod_max_order_amount),
            };

            if ($ok) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    /** Yönteme bağlı ek ücret (kapıda ödeme). */
    public function fee(PaymentMethod $method): Money
    {
        $settings = resolve(PaymentSettings::class);

        return $method === PaymentMethod::CashOnDelivery
            ? Money::of($settings->cod_fee, store()->currency())
            : Money::zero(store()->currency());
    }

    public function feeVatRate(): int
    {
        return resolve(PaymentSettings::class)->cod_fee_vat_rate;
    }

    public function isPayable(Order $order): bool
    {
        return $order->status === OrderStatus::PendingPayment;
    }
}
