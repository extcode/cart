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
 * A service which is booked with every label of a parcel option, e.g. the
 * delivery to the recipient only.
 *
 * @internal
 */
final readonly class CarrierService
{
    public function __construct(
        public string $identifier,
        public string $title,
    ) {
    }
}
