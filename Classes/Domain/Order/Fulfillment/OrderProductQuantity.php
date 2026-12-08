<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
final readonly class OrderProductQuantity
{
    public function __construct(
        public int $orderProductUid,
        public bool $isShippable,
        public int $orderedCount,
        public int $countInUncanceledShipments = 0,
        public int $shippedCount = 0,
        public bool $isCancelable = true,
        public bool $isReturnable = true,
        public int $countInUnrejectedCancellations = 0,
        public int $canceledCount = 0,
        public int $countInUnrejectedReturns = 0,
        public int $returnedCount = 0,
    ) {
    }

    public function getCountAvailableForShipment(): int
    {
        if (!$this->isShippable) {
            return 0;
        }

        return $this->getCountAvailableForCancellation();
    }

    public function getCountAvailableForCancellation(): int
    {
        return max(0, $this->orderedCount - $this->countInUncanceledShipments - $this->countInUnrejectedCancellations);
    }

    public function getCountAvailableForReturn(): int
    {
        return max(0, $this->shippedCount - $this->countInUnrejectedReturns);
    }

    public function isCompletelyShipped(): bool
    {
        return $this->shippedCount >= $this->orderedCount - $this->canceledCount;
    }

    public function isCompletelyCanceled(): bool
    {
        return $this->canceledCount >= $this->orderedCount;
    }
}
