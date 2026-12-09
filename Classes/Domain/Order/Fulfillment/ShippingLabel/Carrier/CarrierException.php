<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use RuntimeException;

/**
 * The message is shown to the editor, e.g. the validation message of the
 * carrier API.
 *
 * @internal
 */
final class CarrierException extends RuntimeException
{
}
