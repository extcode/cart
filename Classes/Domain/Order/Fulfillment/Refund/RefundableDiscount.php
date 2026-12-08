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
 * A coupon of the order as it is refunded, the amounts are positive.
 *
 * @internal
 */
final readonly class RefundableDiscount
{
    public function __construct(
        public int $uid,
        public string $title,
        public float $gross,
        public float $tax,
        /**
         * The tax class the coupon was configured with, 0 if unknown.
         */
        public int $taxClassUid,
        /**
         * A percentage coupon reduces each product, so its share follows the
         * tax classes of the products; other coupons are booked in their own
         * tax class like on the invoice.
         */
        public bool $isPercentage,
        /**
         * @var array<int, float> uid of the tax class of the order => tax, empty if unknown
         */
        public array $taxes = [],
    ) {
    }
}
