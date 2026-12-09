<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A carrier extension, e.g. cart_dhl, implements this interface to create
 * shipping labels via the API of the carrier. The access data are read from
 * the settings of the site of the order.
 *
 * @internal
 */
#[AutoconfigureTag(name: CarrierInterface::TAG_NAME)]
interface CarrierInterface
{
    public const TAG_NAME = 'cart.shipping_label.carrier';

    /**
     * Must not change, it is stored with the parcel options and labels.
     */
    public function getIdentifier(): string;

    public function getTitle(): string;

    /**
     * @return list<CarrierProduct>
     */
    public function getProducts(): array;

    /**
     * @return list<CarrierService>
     */
    public function getServices(): array;

    public function isConfigured(LabelContext $context): bool;

    /**
     * @throws CarrierException
     */
    public function createLabel(LabelRequest $request): CreatedLabel;

    /**
     * @throws CarrierException
     */
    public function createReturnLabel(ReturnLabelRequest $request): CreatedLabel;

    /**
     * False if the carrier API cannot cancel the label, e.g. a return label
     * or a shipment after the end of day closing. The label is then only
     * voided in the shop.
     */
    public function canCancel(CancelRequest $request): bool;

    /**
     * @throws CarrierException
     */
    public function cancel(CancelRequest $request): void;
}
