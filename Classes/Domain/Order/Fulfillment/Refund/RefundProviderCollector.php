<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Event\Order\CollectRefundProvidersEvent;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * @internal
 */
final readonly class RefundProviderCollector
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @return array<string, string> identifier => label
     */
    public function collect(Item $orderItem): array
    {
        $collectRefundProvidersEvent = new CollectRefundProvidersEvent($orderItem);
        $this->eventDispatcher->dispatch($collectRefundProvidersEvent);

        return $collectRefundProvidersEvent->getRefundProviders();
    }
}
