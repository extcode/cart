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
 * A product of an accepted cancellation or return to put back into stock,
 * with the data of the ordered product the product extensions find their
 * stock with.
 *
 * @internal
 */
final readonly class RestockProduct
{
    public function __construct(
        public int $orderProductUid,
        public int $count,
        /**
         * E.g. "CartProducts" or "CartEvents".
         */
        public string $productType,
        public int $productId,
        /**
         * BeVariantInterface::getId() of the ordered backend variant, empty for
         * a product without backend variants and for orders placed before cart
         * stored it.
         */
        public string $beVariantIdentifier,
        public string $sku,
        /**
         * Null for a cancellation or if the condition is not known.
         */
        public ?ItemCondition $condition,
    ) {
    }
}
