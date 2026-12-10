<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order\Form;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
final readonly class ShippingLabelForm
{
    public function __construct(
        public int $shipment = 0,
        public int $parcelOption = 0,
        public bool $withReturnLabel = false,
    ) {
    }
}
