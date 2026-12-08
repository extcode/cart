<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Shipment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * The shipment status of EXT:cart, other extensions register further ones.
 *
 * @internal
 */
final class ShipmentStatus
{
    public const OPEN = 'open';

    public const IN_PROCESS = 'in_process';

    public const SHIPPED = 'shipped';

    public const DELIVERED = 'delivered';

    public const CANCELED = 'canceled';

    /**
     * The products of a shipment with one of these status count as shipped.
     */
    public const SHIPPED_STATUSES = [
        self::SHIPPED,
        self::DELIVERED,
    ];

    public static function isShipped(string $status): bool
    {
        return in_array($status, self::SHIPPED_STATUSES, true);
    }

    /**
     * Changing a shipped shipment back reduces the shipped count, it is only
     * done to correct a mistake.
     */
    public static function isCorrection(string $fromStatus, string $toStatus): bool
    {
        return self::isShipped($fromStatus) && !self::isShipped($toStatus) && $toStatus !== self::CANCELED;
    }
}
