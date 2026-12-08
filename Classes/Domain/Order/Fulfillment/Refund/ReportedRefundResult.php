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
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;

/**
 * @internal
 */
final readonly class ReportedRefundResult
{
    public function __construct(
        public ReportedRefundOutcome $outcome,
        public ?Refund $refund = null,
        /**
         * The creation of the refund, only for a created refund.
         */
        public ?OrderChange $orderChange = null,
        /**
         * Only for a confirmed or not confirmed refund.
         */
        public ?RefundStatusChangeResult $refundStatusChange = null,
        public ?StatusChangeResult $paymentStatusChange = null,
        /**
         * @var list<string>
         */
        public array $errors = [],
    ) {
    }

    public function isStored(): bool
    {
        return in_array(
            $this->outcome,
            [ReportedRefundOutcome::Created, ReportedRefundOutcome::Confirmed, ReportedRefundOutcome::AlreadyStored],
            true
        );
    }
}
