<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
enum ShippingLabelStatus: string
{
    case Created = 'created';
    case CanceledAtCarrier = 'canceled';
    case VoidedInShop = 'voided';
}
