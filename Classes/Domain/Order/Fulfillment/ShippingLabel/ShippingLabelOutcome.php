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
enum ShippingLabelOutcome
{
    case Created;

    case CanceledAtCarrier;

    case VoidedInShop;

    case NotFound;

    case ShipmentCanceled;

    case AlreadyLabeled;

    case ReturnAlreadyLabeled;

    case ReturnCompleted;

    case MissingAddress;

    case UnknownCountry;

    case NotConfigured;

    case CarrierError;
}
