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
enum RefundCreationOutcome
{
    case Created;

    /**
     * More counts of an ordered product would be refunded than are canceled
     * and returned, see RefundCreationResult::$exceededOrderProductUids.
     */
    case CountExceeded;

    /**
     * The product lines of an ordered product would exceed its value, see
     * RefundCreationResult::$exceededOrderProductUids.
     */
    case AmountExceeded;

    /**
     * The refunds would exceed the paid amount of the order; this can not be
     * overridden.
     */
    case PaidAmountExceeded;

    /**
     * The order is not paid and the site setting
     * extcode.cart.refund.unpaidOrders does not allow refunds for it.
     */
    case NotPaid;

    /**
     * A listener of the BeforeRefundCreationEvent vetoed the creation and the
     * veto was not overridden, see RefundCreationResult::$vetoReason.
     */
    case Vetoed;
}
