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
final readonly class SuggestedParcelOption
{
    public function __construct(
        public ParcelOption $parcelOption,
        public bool $coversValue,
        public bool $meetsTrackingRequirement,
        public bool $isRecommended = false,
    ) {
    }

    public function isSuitable(): bool
    {
        return $this->coversValue && $this->meetsTrackingRequirement;
    }

    public function withRecommendation(): self
    {
        return new self($this->parcelOption, $this->coversValue, $this->meetsTrackingRequirement, true);
    }
}
