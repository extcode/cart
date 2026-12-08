<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\History\OrderChange;

/**
 * @internal
 */
final readonly class RefundExecutionResult
{
    public function __construct(
        public RefundExecutionOutcome $outcome,
        public string $transactionId = '',
        public string $reason = '',
        public ?OrderChange $orderChange = null,
        /**
         * Only if the provider refunded the refund.
         */
        public ?RefundStatusChangeResult $refundStatusChange = null,
    ) {
    }

    public function isExecuted(): bool
    {
        return in_array($this->outcome, [RefundExecutionOutcome::Refunded, RefundExecutionOutcome::Pending], true);
    }
}
