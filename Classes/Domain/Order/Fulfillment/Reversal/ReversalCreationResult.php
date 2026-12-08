<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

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
final readonly class ReversalCreationResult
{
    public function __construct(
        public ReversalCreationOutcome $outcome,
        public ?Reversal $reversal = null,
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
        return $this->outcome === ReversalCreationOutcome::Created;
    }
}
