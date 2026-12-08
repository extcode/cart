<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * The shipping or the payment of the order as it is refunded.
 *
 * @internal
 */
final readonly class RefundableService
{
    public function __construct(
        public string $title,
        public float $gross,
        public float $net,
        public float $tax,
        public int $taxClassUid,
    ) {
    }
}
