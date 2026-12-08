<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Shipment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;

/**
 * No Extbase model: shipments are only written by services in database
 * transactions.
 *
 * @internal
 */
final readonly class Shipment
{
    public function __construct(
        public int $orderItemUid,
        public string $status,
        /**
         * @var list<ShipmentProduct>
         */
        public array $products = [],
        public string $carrier = '',
        public string $trackingNumber = '',
        public string $trackingUrl = '',
        public ?DateTimeImmutable $shippedDate = null,
        public string $note = '',
        /**
         * A replacement may exceed the ordered count by the returned count.
         */
        public bool $isReplacement = false,
        public int $uid = 0,
    ) {
    }

    public function getOrderChangeSubject(): string
    {
        return 'shipment:' . $this->uid;
    }

    public function isShipped(): bool
    {
        return ShipmentStatus::isShipped($this->status);
    }

    public function withStatusChangedAt(string $status, DateTimeImmutable $date): self
    {
        $shippedDate = match (true) {
            ShipmentStatus::isCorrection($this->status, $status) => null,
            ShipmentStatus::isShipped($status) => $this->shippedDate ?? $date,
            default => $this->shippedDate,
        };

        return new self(
            $this->orderItemUid,
            $status,
            $this->products,
            $this->carrier,
            $this->trackingNumber,
            $this->trackingUrl,
            $shippedDate,
            $this->note,
            $this->isReplacement,
            $this->uid,
        );
    }
}
