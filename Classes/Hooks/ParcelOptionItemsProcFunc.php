<?php

declare(strict_types=1);

namespace Extcode\Cart\Hooks;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\CarrierRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * The carriers, their products and services are provided by the installed
 * carrier extensions, the carrier APIs cannot list the booked ones.
 *
 * @internal
 */
#[Autoconfigure(public: true)]
final readonly class ParcelOptionItemsProcFunc
{
    public function __construct(
        private CarrierRegistry $carrierRegistry,
    ) {
    }

    /**
     * @param array{items: array<array-key, mixed>} $parameters
     */
    public function addCarriers(array &$parameters): void
    {
        foreach ($this->carrierRegistry->getCarriers() as $identifier => $carrier) {
            $parameters['items'][] = ['label' => $carrier->getTitle(), 'value' => $identifier];
        }
    }

    /**
     * @param array{items: array<array-key, mixed>, row: array<string, mixed>} $parameters
     */
    public function addProducts(array &$parameters): void
    {
        foreach ($this->carrierRegistry->findCarrier(self::getCarrierIdentifier($parameters['row']))?->getProducts() ?? [] as $product) {
            $parameters['items'][] = ['label' => $product->title, 'value' => $product->identifier];
        }
    }

    /**
     * @param array{items: array<array-key, mixed>, row: array<string, mixed>} $parameters
     */
    public function addServices(array &$parameters): void
    {
        foreach ($this->carrierRegistry->findCarrier(self::getCarrierIdentifier($parameters['row']))?->getServices() ?? [] as $service) {
            $parameters['items'][] = ['label' => $service->title, 'value' => $service->identifier];
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function getCarrierIdentifier(array $row): string
    {
        // FormEngine passes the value of a select field as list
        $carrier = $row['carrier'] ?? '';
        if (is_array($carrier)) {
            $carrier = $carrier[0] ?? '';
        }

        return is_string($carrier) ? $carrier : '';
    }
}
