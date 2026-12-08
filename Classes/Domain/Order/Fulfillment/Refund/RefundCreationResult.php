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
final readonly class RefundCreationResult
{
    public function __construct(
        public RefundCreationOutcome $outcome,
        public ?Refund $refund = null,
        public ?OrderChange $orderChange = null,
        /**
         * The products whose count or amount would be exceeded, also set if
         * an editor overrode the check.
         *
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
        public ?StatusChangeResult $paymentStatusChange = null,
    ) {
    }

    public function isCreated(): bool
    {
        return $this->outcome === RefundCreationOutcome::Created;
    }
}
