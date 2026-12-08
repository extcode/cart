<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Status\StatusChangeResult;

/**
 * @internal
 */
final readonly class RefundStatusChangeResult
{
    public function __construct(
        public StatusChangeResult $refundStatusChange,
        public ?StatusChangeResult $paymentStatusChange = null,
    ) {
    }

    public function isChanged(): bool
    {
        return $this->refundStatusChange->isChanged();
    }
}
