<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;

/**
 * No Extbase model: the content of the documents is loaded only for the download.
 *
 * @internal
 */
final readonly class ShippingLabel
{
    public function __construct(
        public int $orderItemUid,
        public ShippingLabelType $type,
        public ShippingLabelStatus $status,
        public string $carrier,
        public string $trackingNumber,
        public ?int $shipmentUid = null,
        public string $parcelOptionTitle = '',
        public string $carrierReference = '',
        public ?DateTimeImmutable $creationDate = null,
        public ?int $reversalUid = null,
        /**
         * @var list<ShippingLabelDocument>
         */
        public array $documents = [],
        public int $uid = 0,
    ) {
    }

    public function isActive(): bool
    {
        return $this->status === ShippingLabelStatus::Created;
    }

    public function isReturnLabel(): bool
    {
        return $this->type === ShippingLabelType::Return;
    }

    public function getOrderChangeSubject(): string
    {
        return match (true) {
            $this->reversalUid !== null => 'reversal:' . $this->reversalUid,
            $this->shipmentUid !== null => 'shipment:' . $this->shipmentUid,
            default => '',
        };
    }
}
