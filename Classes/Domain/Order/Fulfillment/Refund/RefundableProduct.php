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
 * An ordered product as it is refunded: the amounts are the ones of all
 * ordered counts.
 *
 * @internal
 */
final readonly class RefundableProduct
{
    public function __construct(
        public int $uid,
        public string $title,
        public int $count,
        public float $gross,
        public float $net,
        public float $tax,
        public int $taxClassUid,
        public bool $isShippable,
    ) {
    }
}
