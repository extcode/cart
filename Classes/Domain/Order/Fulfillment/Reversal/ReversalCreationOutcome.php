<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
enum ReversalCreationOutcome
{
    case Created;

    case QuantityExceeded;

    /**
     * A listener of the BeforeReversalCreationEvent vetoed the creation and
     * the veto was not overridden, see ReversalCreationResult::$vetoReason.
     */
    case Vetoed;
}
