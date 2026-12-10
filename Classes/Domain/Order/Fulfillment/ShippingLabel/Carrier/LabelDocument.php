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
 * A document of the carrier as it is returned by its API, cart does not
 * convert it.
 *
 * @internal
 */
final readonly class LabelDocument
{
    public function __construct(
        public LabelDocumentType $type,
        public string $binaryContent,
        public string $mediaType = 'application/pdf',
        public string $title = '',
    ) {
    }
}
