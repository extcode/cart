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
 * @internal
 */
final readonly class CreatedLabel
{
    public function __construct(
        public string $trackingNumber,
        /**
         * @var list<LabelDocument>
         */
        public array $documents,
        public string $trackingUrl = '',
        public string $carrierReference = '',
        public ?self $returnLabel = null,
        public string $returnLabelErrorMessage = '',
    ) {
    }
}
