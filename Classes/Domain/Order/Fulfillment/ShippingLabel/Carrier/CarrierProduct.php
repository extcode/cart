<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use InvalidArgumentException;
use TYPO3\CMS\Core\Country\Country;

/**
 * @internal
 */
final readonly class CarrierProduct
{
    /**
     * @param list<string> $alpha2CountryCodes empty for all countries which are not excluded
     * @param list<string> $excludedAlpha2CountryCodes
     *
     * @throws InvalidArgumentException if a country code is not upper case ISO 3166-1 alpha-2
     */
    public function __construct(
        public string $identifier,
        public string $title,
        public array $alpha2CountryCodes = [],
        public array $excludedAlpha2CountryCodes = [],
        public ?int $maximumWeightInGram = null,
    ) {
        foreach ([...$alpha2CountryCodes, ...$excludedAlpha2CountryCodes] as $countryCode) {
            if (preg_match('/^[A-Z]{2}$/', $countryCode) !== 1) {
                throw new InvalidArgumentException(
                    'The country code "' . $countryCode . '" of the carrier product "' . $identifier . '" is no upper case ISO 3166-1 alpha-2 code.',
                    1796920001
                );
            }
        }
    }

    public function supportsCountry(Country $country): bool
    {
        $countryCode = $country->getAlpha2IsoCode();
        if (in_array($countryCode, $this->excludedAlpha2CountryCodes, true)) {
            return false;
        }

        return $this->alpha2CountryCodes === [] || in_array($countryCode, $this->alpha2CountryCodes, true);
    }
}
