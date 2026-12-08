<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Shipment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;

/**
 * @internal
 */
final readonly class RemainingShipmentFactory
{
    public function __construct(
        private OrderProductQuantityCalculator $orderProductQuantityCalculator,
    ) {
    }

    public function createWithAllCountsAvailableForShipment(int $orderItemUid, string $status): ?Shipment
    {
        $shipmentProducts = [];
        foreach ($this->orderProductQuantityCalculator->calculateForOrderItem($orderItemUid) as $orderProductQuantity) {
            $countAvailableForShipment = $orderProductQuantity->getCountAvailableForShipment();
            if ($countAvailableForShipment > 0) {
                $shipmentProducts[] = new ShipmentProduct(
                    orderProductUid: $orderProductQuantity->orderProductUid,
                    count: $countAvailableForShipment
                );
            }
        }

        if ($shipmentProducts === []) {
            return null;
        }

        return new Shipment(orderItemUid: $orderItemUid, status: $status, products: $shipmentProducts);
    }
}
