<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;

final readonly class OrderReturnCreationResult
{
    public function __construct(
        public OrderReturnCreationOutcome $outcome,
        public ?OrderReturn $orderReturn = null,
        public ?OrderChange $orderChange = null,
        /**
         * @var list<int>
         */
        public array $exceededOrderProductUids = [],
        /**
         * Also set if an editor overrode the veto.
         */
        public string $vetoReason = '',
        /**
         * @var list<string>
         */
        public array $errors = [],
        public ?StatusChangeResult $shippingStatusChange = null,
    ) {
    }

    public function isCreated(): bool
    {
        return $this->outcome === OrderReturnCreationOutcome::Created;
    }
}
