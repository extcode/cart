<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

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
 */
final readonly class Shipment
{
    private const SHIPPED_STATUSES = [
        ShipmentStatus::SHIPPED,
        ShipmentStatus::DELIVERED,
    ];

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
        return in_array($this->status, self::SHIPPED_STATUSES, true);
    }

    public function withStatusChangedAt(string $status, DateTimeImmutable $date): self
    {
        $isShipped = in_array($status, self::SHIPPED_STATUSES, true);

        return new self(
            $this->orderItemUid,
            $status,
            $this->products,
            $this->carrier,
            $this->trackingNumber,
            $this->trackingUrl,
            $this->shippedDate ?? ($isShipped ? $date : null),
            $this->note,
            $this->isReplacement,
            $this->uid,
        );
    }
}
