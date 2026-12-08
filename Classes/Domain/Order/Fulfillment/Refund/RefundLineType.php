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
enum RefundLineType: string
{
    /**
     * A count of an ordered product, or count 0 with an amount for a price
     * reduction, e.g. because of a defect.
     */
    case Product = 'product';

    /**
     * The share of a coupon in one tax class, negative.
     */
    case Discount = 'discount';

    case Shipping = 'shipping';

    case Payment = 'payment';

    /**
     * Any amount, e.g. goodwill, or negative for return costs; also a refund
     * reported by the payment provider without details.
     */
    case Free = 'free';
}
