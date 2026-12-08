<?php

declare(strict_types=1);

namespace Extcode\Cart\Event\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\ProviderRefundResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Executes a pending refund at the payment provider. The payment extension of
 * the refund provider calls the API of the provider and sets its answer.
 *
 * @internal
 */
final class ExecuteRefundEvent implements StoppableEventInterface
{
    private ?ProviderRefundResult $result = null;

    public function __construct(
        private readonly Item $orderItem,
        private readonly Refund $refund,
        private readonly string $refundProvider,
    ) {
    }

    public function getOrderItem(): Item
    {
        return $this->orderItem;
    }

    public function getRefund(): Refund
    {
        return $this->refund;
    }

    /**
     * The identifier added in the CollectRefundProvidersEvent, the listener
     * only executes refunds of its own provider.
     */
    public function getRefundProvider(): string
    {
        return $this->refundProvider;
    }

    /**
     * The gross of the refund, also for refunds with negative lines like
     * return costs.
     */
    public function getAmount(): float
    {
        return $this->refund->getGross();
    }

    public function setResult(ProviderRefundResult $result): void
    {
        $this->result = $result;
    }

    public function getResult(): ?ProviderRefundResult
    {
        return $this->result;
    }

    public function isPropagationStopped(): bool
    {
        return $this->result !== null;
    }
}
