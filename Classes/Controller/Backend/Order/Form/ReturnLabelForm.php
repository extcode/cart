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
final readonly class ReturnLabelForm
{
    public function __construct(
        public string $carrier = '',
        public int $shippingLabel = 0,
        public int $reversal = 0,
    ) {
    }

    public function getShippingLabelUid(): ?int
    {
        return $this->shippingLabel > 0 ? $this->shippingLabel : null;
    }

    public function getReversalUid(): ?int
    {
        return $this->reversal > 0 ? $this->reversal : null;
    }
}
