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
 * The answer of the payment provider to a refund executed by a payment
 * extension.
 *
 * @internal
 */
final readonly class ProviderRefundResult
{
    private function __construct(
        public RefundExecutionOutcome $outcome,
        /**
         * The id of the refund at the provider.
         */
        public string $transactionId = '',
        public string $reason = '',
    ) {
    }

    public static function refunded(string $transactionId): self
    {
        return new self(RefundExecutionOutcome::Refunded, $transactionId);
    }

    /**
     * The provider accepted the refund but did not pay it back yet, e.g. until
     * a webhook confirms it via ReportedRefundService::report().
     */
    public static function pending(string $transactionId): self
    {
        return new self(RefundExecutionOutcome::Pending, $transactionId);
    }

    public static function failed(string $reason): self
    {
        return new self(RefundExecutionOutcome::Failed, reason: $reason);
    }
}
