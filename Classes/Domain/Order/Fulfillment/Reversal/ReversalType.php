<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\ServiceType;

/**
 * @internal
 */
enum ReversalType: string
{
    /**
     * Before the ordered products are shipped.
     */
    case Cancellation = 'cancellation';

    /**
     * After the ordered products are shipped.
     */
    case Return = 'return';

    public function getStatusType(): ServiceType
    {
        return match ($this) {
            self::Cancellation => ServiceType::Cancellation,
            self::Return => ServiceType::Return,
        };
    }

    public function getOrderChangeType(): string
    {
        return match ($this) {
            self::Cancellation => OrderChangeType::CANCELLATION_STATUS,
            self::Return => OrderChangeType::RETURN_STATUS,
        };
    }
}
