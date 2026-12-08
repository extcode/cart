<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Status\PaymentStatus;

/**
 * @internal
 */
final class PaymentStatusDerivation
{
    /**
     * Only these status are derived, e.g. an order which was never paid
     * keeps its status.
     */
    private const PAID_STATUSES = [
        PaymentStatus::PAID,
        PaymentStatus::PARTIALLY_REFUNDED,
        PaymentStatus::REFUNDED,
    ];

    /**
     * Amounts below a cent are rounding differences.
     */
    private const TOLERANCE = 0.005;

    public static function derive(string $storedStatus, float $refundedGross, float $paidAmount): string
    {
        if (!in_array($storedStatus, self::PAID_STATUSES, true)) {
            return $storedStatus;
        }

        return match (true) {
            $refundedGross >= $paidAmount - self::TOLERANCE && $refundedGross >= self::TOLERANCE => PaymentStatus::REFUNDED,
            $refundedGross >= self::TOLERANCE => PaymentStatus::PARTIALLY_REFUNDED,
            default => PaymentStatus::PAID,
        };
    }
}
