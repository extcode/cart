<?php

declare(strict_types=1);

namespace Extcode\Cart\Event\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantities;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Use it for checks only, not for side effects: the creation can still fail
 * afterwards, e.g. if another request canceled the products in the meantime.
 * Side effects belong to the AfterReversalCreationEvent.
 *
 * An editor in the backend may override a veto with a reason, then the
 * cancellation or return is created anyway.
 *
 * @internal
 */
final class BeforeReversalCreationEvent implements StoppableEventInterface
{
    private string $vetoReason = '';

    private bool $vetoed = false;

    public function __construct(
        private readonly Reversal $reversal,
        private readonly OrderProductQuantities $orderProductQuantities,
        private readonly OrderChangeSource $source,
        private readonly string $initiator,
        private readonly int $backendUserUid,
    ) {
    }

    public function getReversal(): Reversal
    {
        return $this->reversal;
    }

    public function getOrderProductQuantities(): OrderProductQuantities
    {
        return $this->orderProductQuantities;
    }

    public function getSource(): OrderChangeSource
    {
        return $this->source;
    }

    public function getInitiator(): string
    {
        return $this->initiator;
    }

    public function getBackendUserUid(): int
    {
        return $this->backendUserUid;
    }

    public function veto(string $reason): void
    {
        $this->vetoed = true;
        $this->vetoReason = $reason;
    }

    public function isVetoed(): bool
    {
        return $this->vetoed;
    }

    public function getVetoReason(): string
    {
        return $this->vetoReason;
    }

    public function isPropagationStopped(): bool
    {
        return $this->vetoed;
    }
}
