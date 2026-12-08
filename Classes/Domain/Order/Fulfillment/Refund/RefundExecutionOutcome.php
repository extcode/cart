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
enum RefundExecutionOutcome: string
{
    case Refunded = 'refunded';

    /**
     * The provider accepted the refund, the refund stays pending until the
     * provider confirms it.
     */
    case Pending = 'pending';

    /**
     * The refund stays pending, so it can be executed again or changed by hand.
     */
    case Failed = 'failed';

    /**
     * No payment extension executed the refund, e.g. the extension of the
     * provider was removed.
     */
    case NotHandled = 'not_handled';

    /**
     * Only pending refunds are executed.
     */
    case NotPending = 'not_pending';

    /**
     * The refund has a transaction id, the provider knows it already.
     */
    case AlreadyExecuted = 'already_executed';
}
