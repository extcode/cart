<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Country\Country;

/**
 * Insurance and tracking are often only included in the more expensive
 * products of a carrier, so the cheapest option which covers the value of
 * the goods is recommended.
 *
 * @internal
 */
final readonly class ParcelOptionSuggestion
{
    public function __construct(
        private CarrierRegistry $carrierRegistry,
    ) {
    }

    /**
     * @param list<ParcelOption> $parcelOptions
     *
     * @return list<SuggestedParcelOption> suitable options first, the cheapest first
     */
    public function suggest(array $parcelOptions, ?Country $country, float $valueOfGoods, float $valueOfGoodsRequiringTracking = 0.0): array
    {
        $suggestions = [];
        foreach ($parcelOptions as $parcelOption) {
            if (!$this->canBeSentTo($parcelOption, $country)) {
                continue;
            }
            $suggestions[] = new SuggestedParcelOption(
                $parcelOption,
                coversValue: $parcelOption->coverageIncludingAdditionalInsurance >= $valueOfGoods,
                meetsTrackingRequirement: $parcelOption->hasTracking || $valueOfGoods < $valueOfGoodsRequiringTracking,
            );
        }

        usort(
            $suggestions,
            static fn (SuggestedParcelOption $a, SuggestedParcelOption $b): int => [!$a->isSuitable(), $a->parcelOption->contractPrice]
                <=> [!$b->isSuitable(), $b->parcelOption->contractPrice]
        );

        if (($suggestions[0] ?? null)?->isSuitable() === true) {
            $suggestions[0] = $suggestions[0]->withRecommendation();
        }

        return $suggestions;
    }

    private function canBeSentTo(ParcelOption $parcelOption, ?Country $country): bool
    {
        $carrier = $this->carrierRegistry->findCarrier($parcelOption->carrier);
        if ($carrier === null) {
            return false;
        }

        foreach ($carrier->getProducts() as $product) {
            if ($product->identifier === $parcelOption->product) {
                return $country === null || $product->supportsCountry($country);
            }
        }

        return false;
    }
}
