<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ParcelOption;

/**
 * @internal
 */
final readonly class LabelRequest
{
    public function __construct(
        public LabelContext $context,
        public ParcelOption $parcelOption,
        public LabelAddress $receiver,
        public string $orderNumber,
        public bool $withReturnLabel = false,
    ) {
    }
}
