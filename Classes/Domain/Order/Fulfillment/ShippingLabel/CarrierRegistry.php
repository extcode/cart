<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierInterface;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * @internal
 */
final readonly class CarrierRegistry
{
    /**
     * @var array<string, CarrierInterface>
     */
    private array $carriers;

    /**
     * @param iterable<CarrierInterface> $carriers
     */
    public function __construct(
        #[AutowireIterator(CarrierInterface::TAG_NAME)]
        iterable $carriers,
    ) {
        $carriersByIdentifier = [];
        foreach ($carriers as $carrier) {
            $carriersByIdentifier[$carrier->getIdentifier()] = $carrier;
        }
        $this->carriers = $carriersByIdentifier;
    }

    public function hasCarriers(): bool
    {
        return $this->carriers !== [];
    }

    /**
     * @return array<string, CarrierInterface> by identifier
     */
    public function getCarriers(): array
    {
        return $this->carriers;
    }

    public function findCarrier(string $identifier): ?CarrierInterface
    {
        return $this->carriers[$identifier] ?? null;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getCarrier(string $identifier): CarrierInterface
    {
        return $this->carriers[$identifier]
            ?? throw new InvalidArgumentException('The carrier "' . $identifier . '" is not installed.', 1796900001);
    }
}
