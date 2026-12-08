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
 * @internal
 */
final readonly class RefundLine
{
    public function __construct(
        public RefundLineType $type,
        public float $gross,
        public float $net,
        public float $tax,
        /**
         * The uid of the tax class of the order, each line has one tax class.
         */
        public int $taxClassUid,
        public string $title = '',
        public int $count = 0,
        /**
         * Only for the type product.
         */
        public int $orderProductUid = 0,
        /**
         * Only for the type discount.
         */
        public int $orderDiscountUid = 0,
        public int $uid = 0,
    ) {
    }
}
