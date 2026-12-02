<?php

declare(strict_types=1);

namespace App\Domain\Order\Exceptions;

use App\Domain\Order\Enums\OrderStatus;
use DomainException;

final class OrderException extends DomainException
{
    public static function invalidTransition(OrderStatus $from, OrderStatus $to): self
    {
        return new self("Sipariş \"{$from->getLabel()}\" durumundan \"{$to->getLabel()}\" durumuna geçirilemez.");
    }

    public static function shipmentExceeds(string $item): self
    {
        return new self("\"{$item}\" için gönderilecek adet, kalan adetten fazla.");
    }

    public static function nothingToShip(): self
    {
        return new self('Gönderilecek ürün seçilmedi.');
    }

    public static function returnNotAllowed(string $why): self
    {
        return new self("İade talebi oluşturulamaz: {$why}");
    }
}
