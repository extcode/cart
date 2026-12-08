<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Status\ShippingStatus;

/**
 * @internal
 */
final class ShippingStatusDerivation
{
    private const DERIVED_STATUSES = [
        ShippingStatus::PARTIALLY_SHIPPED,
        ShippingStatus::SHIPPED,
        ShippingStatus::CANCELED,
    ];

    public static function derive(string $storedStatus, OrderProductQuantities $orderProductQuantities): string
    {
        return match (true) {
            !$orderProductQuantities->hasShippableProducts() => ShippingStatus::NOT_REQUIRED,
            $orderProductQuantities->isEverythingCanceled() => ShippingStatus::CANCELED,
            $orderProductQuantities->isEverythingShipped() => ShippingStatus::SHIPPED,
            $orderProductQuantities->isAnythingShipped() => ShippingStatus::PARTIALLY_SHIPPED,
            in_array($storedStatus, self::DERIVED_STATUSES, true) => ShippingStatus::IN_PROCESS,
            default => $storedStatus,
        };
    }
}
