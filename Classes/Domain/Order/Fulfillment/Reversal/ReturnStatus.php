<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * The return status of EXT:cart, other extensions register further ones.
 *
 * @internal
 */
final class ReturnStatus
{
    public const REQUESTED = 'requested';

    public const RECEIVED = 'received';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    /**
     * Listeners restock or refund on these status, which can not be undone by
     * a status change. The cancellation status have the same identifiers.
     */
    private const FINAL_STATUSES = [
        self::ACCEPTED,
        self::REJECTED,
    ];

    public static function isFinal(string $status): bool
    {
        return in_array($status, self::FINAL_STATUSES, true);
    }
}
