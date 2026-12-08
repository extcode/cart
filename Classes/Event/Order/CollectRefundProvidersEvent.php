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

/**
 * Asks the payment extensions which of them can refund the order at their
 * provider, e.g. cart_paypal for an order paid with PayPal. The backend offers
 * each of them when a refund is created or a pending refund is executed.
 *
 * @internal
 */
final class CollectRefundProvidersEvent
{
    /**
     * @var array<string, string> identifier => label
     */
    private array $refundProviders = [];

    public function __construct(
        private readonly Item $orderItem,
    ) {
    }

    public function getOrderItem(): Item
    {
        return $this->orderItem;
    }

    public function addRefundProvider(string $identifier, string $label): void
    {
        $this->refundProviders[$identifier] = $label;
    }

    /**
     * @return array<string, string> identifier => label
     */
    public function getRefundProviders(): array
    {
        return $this->refundProviders;
    }
}
