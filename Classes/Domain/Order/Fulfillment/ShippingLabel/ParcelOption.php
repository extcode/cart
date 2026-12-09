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
 * A record maintained by the editor, e.g. "Parcel up to 5 kg", because
 * the shop knows neither weight nor size of the products.
 *
 * @internal
 */
final readonly class ParcelOption
{
    public function __construct(
        public int $uid,
        public string $title,
        public string $carrier,
        public string $product,
        /**
         * @var list<string>
         */
        public array $services,
        public int $weightInGram,
        public int $lengthInMillimeter = 0,
        public int $widthInMillimeter = 0,
        public int $heightInMillimeter = 0,
        public bool $hasTracking = false,
        public float $coverageIncludingAdditionalInsurance = 0.0,
        public float $additionalInsurance = 0.0,
        public float $contractPrice = 0.0,
    ) {
    }

    public function hasDimensions(): bool
    {
        return $this->lengthInMillimeter > 0 && $this->widthInMillimeter > 0 && $this->heightInMillimeter > 0;
    }

    public function hasService(string $identifier): bool
    {
        return in_array($identifier, $this->services, true);
    }
}
