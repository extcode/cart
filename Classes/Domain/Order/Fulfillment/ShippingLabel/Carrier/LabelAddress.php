<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\AbstractAddress;
use TYPO3\CMS\Core\Country\Country;

/**
 * @internal
 */
final readonly class LabelAddress
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $street,
        public string $streetNumber,
        public string $zip,
        public string $city,
        public Country $country,
        public string $company = '',
        public string $addition = '',
        public string $email = '',
        public string $phone = '',
    ) {
    }

    public function getName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    public static function fromOrderAddress(AbstractAddress $orderAddress, Country $country): self
    {
        return new self(
            firstName: trim($orderAddress->getFirstName()),
            lastName: trim($orderAddress->getLastName()),
            street: trim($orderAddress->getStreet()),
            streetNumber: trim($orderAddress->getStreetNumber()),
            zip: trim($orderAddress->getZip()),
            city: trim($orderAddress->getCity()),
            country: $country,
            company: trim($orderAddress->getCompany()),
            addition: trim($orderAddress->getAddition()),
            email: trim($orderAddress->getEmail()),
            phone: trim($orderAddress->getPhone()),
        );
    }
}
