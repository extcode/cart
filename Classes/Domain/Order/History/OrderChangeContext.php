<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\History;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;

/**
 * Where a change of an order comes from, written with it to the order
 * history. Created with the OrderChangeContextFactory.
 *
 * @internal
 */
final readonly class OrderChangeContext
{
    public function __construct(
        public OrderChangeSource $source,
        public DateTimeImmutable $date,
        /**
         * 0 if there is none, e.g. on the CLI.
         */
        public int $backendUserUid = 0,
        /**
         * Who or what triggered the change if not a backend user, e.g. "cart_paypal" or "erp_sync".
         */
        public string $initiator = '',
    ) {
    }
}
