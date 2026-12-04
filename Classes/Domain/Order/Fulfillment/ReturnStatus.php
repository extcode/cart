<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * The return status of EXT:cart, other extensions register further ones.
 */
final class ReturnStatus
{
    public const REQUESTED = 'requested';

    public const RECEIVED = 'received';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';
}
