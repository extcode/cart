<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Model\Order\Product;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use TYPO3\CMS\Core\Country\CountryProvider;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * @internal
 */
final readonly class ShippingLabelOverview
{
    public const TRACKING_FROM_VALUE_SETTING = 'extcode.cart.shippingLabel.trackingFromValue';

    public function __construct(
        private CarrierRegistry $carrierRegistry,
        private ParcelOptionRepository $parcelOptionRepository,
        private ParcelOptionSuggestion $parcelOptionSuggestion,
        private ShippingLabelRepository $shippingLabelRepository,
        private ReversalRepository $reversalRepository,
        private SiteFinder $siteFinder,
        private CountryProvider $countryProvider,
    ) {
    }

    /**
     * @param list<Shipment> $shipments
     *
     * @return array<string, mixed>
     */
    public function getTemplateVariables(Item $orderItem, array $shipments): array
    {
        if (!$this->carrierRegistry->hasCarriers()) {
            return ['shippingLabelsEnabled' => false];
        }

        $shippingLabels = $this->shippingLabelRepository->findByOrderItem((int) $orderItem->getUid());
        $activeShippingLabelsByShipment = [];
        $activeReturnLabelsByReversal = [];
        foreach ($shippingLabels as $shippingLabel) {
            if (!$shippingLabel->isActive()) {
                continue;
            }
            if (!$shippingLabel->isReturnLabel() && $shippingLabel->shipmentUid !== null) {
                $activeShippingLabelsByShipment[$shippingLabel->shipmentUid] = $shippingLabel;
            } elseif ($shippingLabel->isReturnLabel() && $shippingLabel->reversalUid !== null) {
                $activeReturnLabelsByReversal[$shippingLabel->reversalUid] = $shippingLabel;
            }
        }

        $returnTitles = [];
        $returnsWithoutReturnLabel = [];
        foreach ($this->reversalRepository->findByOrderItem((int) $orderItem->getUid()) as $reversal) {
            if ($reversal->type !== ReversalType::Return) {
                continue;
            }
            $returnTitles[$reversal->uid] = $reversal->returnNumber !== '' ? $reversal->returnNumber : '#' . $reversal->uid;
            if (!$reversal->isFinal() && !isset($activeReturnLabelsByReversal[$reversal->uid])) {
                $returnsWithoutReturnLabel[] = $reversal;
            }
        }

        $parcelOptions = $this->parcelOptionRepository->findByOrderStoragePid((int) $orderItem->getPid());
        $country = $this->countryProvider->getByIsoCode(
            ($orderItem->getShippingAddress() ?? $orderItem->getBillingAddress())?->getCountry() ?? ''
        );
        $valueOfGoodsRequiringTracking = $this->getValueOfGoodsRequiringTracking($orderItem);
        $suggestionsByShipment = [];
        foreach ($shipments as $shipment) {
            if ($shipment->status === ShipmentStatus::CANCELED || isset($activeShippingLabelsByShipment[$shipment->uid])) {
                continue;
            }
            $suggestionsByShipment[$shipment->uid] = $this->parcelOptionSuggestion->suggest(
                $parcelOptions,
                $country,
                self::getValueOfShipment($orderItem, $shipment),
                $valueOfGoodsRequiringTracking
            );
        }

        $carrierTitles = [];
        foreach ($this->carrierRegistry->getCarriers() as $identifier => $carrier) {
            $carrierTitles[$identifier] = $carrier->getTitle();
        }

        return [
            'shippingLabelsEnabled' => true,
            'shippingLabels' => $shippingLabels,
            'activeShippingLabelsByShipment' => $activeShippingLabelsByShipment,
            'activeReturnLabelsByReversal' => $activeReturnLabelsByReversal,
            'returnTitles' => $returnTitles,
            'returnsWithoutReturnLabel' => $returnsWithoutReturnLabel,
            'parcelOptionSuggestionsByShipment' => $suggestionsByShipment,
            'hasParcelOptions' => $parcelOptions !== [],
            'carrierTitles' => $carrierTitles,
        ];
    }

    private static function getValueOfShipment(Item $orderItem, Shipment $shipment): float
    {
        $orderProductsByUid = [];
        foreach ($orderItem->getProducts() as $orderProduct) {
            $orderProductsByUid[(int) $orderProduct->getUid()] = $orderProduct;
        }

        $value = 0.0;
        foreach ($shipment->products as $shipmentProduct) {
            $orderProduct = $orderProductsByUid[$shipmentProduct->orderProductUid] ?? null;
            if ($orderProduct instanceof Product && $orderProduct->getCount() > 0) {
                $value += $orderProduct->getGross() / $orderProduct->getCount() * $shipmentProduct->count;
            }
        }

        return $value;
    }

    private function getValueOfGoodsRequiringTracking(Item $orderItem): float
    {
        try {
            $value = $this->siteFinder->getSiteByPageId((int) $orderItem->getPid())->getSettings()->get(self::TRACKING_FROM_VALUE_SETTING);
        } catch (SiteNotFoundException) {
            return 0.0;
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }
}
