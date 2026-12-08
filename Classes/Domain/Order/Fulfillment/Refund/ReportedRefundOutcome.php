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
enum ReportedRefundOutcome
{
    /**
     * The refund was made at the provider, e.g. in its dashboard, and is
     * stored as new refund.
     */
    case Created;

    /**
     * The refund executed from the backend was pending and is refunded now.
     */
    case Confirmed;

    /**
     * The pending refund could not be changed to refunded, e.g. a listener
     * vetoed.
     */
    case NotConfirmed;

    /**
     * A refund with this transaction id is refunded or failed already, e.g.
     * the provider sent the notification twice.
     */
    case AlreadyStored;

    /**
     * The feature toggle cart.orderFulfillment is disabled.
     */
    case Disabled;
}
