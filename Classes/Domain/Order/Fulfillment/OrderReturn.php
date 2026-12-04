<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;

/**
 * A cancellation or a return of ordered products. No Extbase model: they are
 * only written by services in database transactions. "Return" alone is a
 * reserved word in PHP and MySQL.
 */
final readonly class OrderReturn
{
    public function __construct(
        public int $orderItemUid,
        public OrderReturnType $type,
        public string $status,
        /**
         * @var list<OrderReturnProduct>
         */
        public array $products = [],
        public string $reason = '',
        public string $returnNumber = '',
        public ?DateTimeImmutable $receivedDate = null,
        /**
         * Why a product was canceled or returned although it is not cancelable or not returnable.
         */
        public string $overrideReason = '',
        public string $note = '',
        public int $uid = 0,
    ) {
    }
}
