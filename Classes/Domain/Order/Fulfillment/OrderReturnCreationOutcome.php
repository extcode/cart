<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

enum OrderReturnCreationOutcome
{
    case Created;

    case QuantityExceeded;

    /**
     * A listener of the BeforeOrderReturnCreationEvent vetoed the creation and
     * the veto was not overridden, see OrderReturnCreationResult::$vetoReason.
     */
    case Vetoed;
}
