<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
final readonly class ReversalProduct
{
    public function __construct(
        public int $orderProductUid,
        public int $count,
        public bool $isRestocked = false,
        /**
         * Null for a cancellation or if the condition is not known yet.
         */
        public ?ItemCondition $condition = null,
        public int $uid = 0,
    ) {
    }
}
