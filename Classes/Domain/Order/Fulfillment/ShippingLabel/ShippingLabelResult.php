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
final readonly class ShippingLabelResult
{
    public function __construct(
        public ShippingLabelOutcome $outcome,
        /**
         * @var list<ShippingLabel>
         */
        public array $shippingLabels = [],
        public string $carrierErrorMessage = '',
        public string $returnLabelErrorMessage = '',
    ) {
    }

    public function isSuccessful(): bool
    {
        return in_array($this->outcome, [ShippingLabelOutcome::Created, ShippingLabelOutcome::CanceledAtCarrier, ShippingLabelOutcome::VoidedInShop], true);
    }
}
