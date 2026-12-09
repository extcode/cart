<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order\Form;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\Shipment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;

/**
 * @internal
 */
final readonly class ShipmentForm
{
    /**
     * @param array<array-key, mixed> $countsByOrderProductUid
     */
    public function __construct(
        public array $countsByOrderProductUid = [],
        public string $status = ShipmentStatus::OPEN,
        public string $carrier = '',
        public string $trackingNumber = '',
        public string $trackingUrl = '',
        public string $note = '',
    ) {
    }

    public function createShipment(int $orderItemUid): Shipment
    {
        return new Shipment(
            orderItemUid: $orderItemUid,
            status: $this->status,
            products: $this->createShipmentProducts(),
            carrier: trim($this->carrier),
            trackingNumber: trim($this->trackingNumber),
            trackingUrl: trim($this->trackingUrl),
            note: trim($this->note),
        );
    }

    // the tracking URL is rendered as link, e.g. a javascript: URL must not get there
    public function hasValidTrackingUrl(): bool
    {
        $trackingUrl = trim($this->trackingUrl);

        return $trackingUrl === ''
            || (
                filter_var($trackingUrl, FILTER_VALIDATE_URL) !== false
                && in_array(mb_strtolower((string) parse_url($trackingUrl, PHP_URL_SCHEME)), ['http', 'https'], true)
            );
    }

    /**
     * @return list<ShipmentProduct>
     */
    private function createShipmentProducts(): array
    {
        $shipmentProducts = [];
        foreach ($this->countsByOrderProductUid as $orderProductUid => $count) {
            if (!is_numeric($orderProductUid) || !is_numeric($count) || (int) $count <= 0) {
                continue;
            }
            $shipmentProducts[] = new ShipmentProduct(orderProductUid: (int) $orderProductUid, count: (int) $count);
        }

        return $shipmentProducts;
    }
}
