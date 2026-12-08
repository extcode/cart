<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Shipment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Status\StatusChangeResult;

/**
 * @internal
 */
final readonly class ShipmentStatusChangeResult
{
    public function __construct(
        public StatusChangeResult $shipmentStatusChange,
        public ?StatusChangeResult $shippingStatusChange = null,
        /**
         * Products whose returns would exceed their shipped count after a
         * correction, the correction was not allowed.
         *
         * @var list<int>
         */
        public array $returnedOrderProductUids = [],
    ) {
    }

    public function isChanged(): bool
    {
        return $this->shipmentStatusChange->isChanged();
    }
}
