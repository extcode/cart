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
 * The refund status of EXT:cart, other extensions register further ones.
 */
final class RefundStatus
{
    public const PENDING = 'pending';

    public const REFUNDED = 'refunded';

    public const FAILED = 'failed';
}
