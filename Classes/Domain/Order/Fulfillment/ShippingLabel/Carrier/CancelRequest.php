<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
final readonly class CancelRequest
{
    public function __construct(
        public LabelContext $context,
        public bool $isReturnLabel,
        public string $trackingNumber,
        public string $carrierReference,
    ) {
    }
}
