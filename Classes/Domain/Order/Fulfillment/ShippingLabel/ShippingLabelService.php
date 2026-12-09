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
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CancelRequest;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierException;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierInterface;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CreatedLabel;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelAddress;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelContext;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelRequest;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\ReturnLabelRequest;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeContext;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use RuntimeException;
use TYPO3\CMS\Core\Country\CountryProvider;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * @internal
 */
final readonly class ShippingLabelService
{
    public function __construct(
        private CarrierRegistry $carrierRegistry,
        private ParcelOptionRepository $parcelOptionRepository,
        private ShippingLabelRepository $shippingLabelRepository,
        private ShipmentRepository $shipmentRepository,
        private ReversalRepository $reversalRepository,
        private OrderChangeRepository $orderChangeRepository,
        private OrderChangeContextFactory $orderChangeContextFactory,
        private SiteFinder $siteFinder,
        private CountryProvider $countryProvider,
    ) {
    }

    public function createShippingLabel(
        Item $orderItem,
        int $shipmentUid,
        int $parcelOptionUid,
        bool $withReturnLabel = false,
        ?OrderChangeContext $orderChangeContext = null
    ): ShippingLabelResult {
        $orderChangeContext ??= $this->orderChangeContextFactory->fromRequest();

        $shipment = $this->shipmentRepository->findByUid($shipmentUid);
        $parcelOption = $this->parcelOptionRepository->findByUid($parcelOptionUid);
        $carrier = $this->carrierRegistry->findCarrier($parcelOption->carrier ?? '');
        if ($shipment === null || $shipment->orderItemUid !== $orderItem->getUid() || $parcelOption === null || $carrier === null) {
            return new ShippingLabelResult(ShippingLabelOutcome::NotFound);
        }
        if ($shipment->status === ShipmentStatus::CANCELED) {
            return new ShippingLabelResult(ShippingLabelOutcome::ShipmentCanceled);
        }
        if ($this->shippingLabelRepository->findActiveShippingLabelOfShipment($shipmentUid) !== null) {
            return new ShippingLabelResult(ShippingLabelOutcome::AlreadyLabeled);
        }
        $receiver = $this->findLabelAddressOfCustomer($orderItem);
        if (!$receiver instanceof LabelAddress) {
            return new ShippingLabelResult($receiver);
        }
        $context = $this->findContext($orderItem, $carrier);
        if ($context === null) {
            return new ShippingLabelResult(ShippingLabelOutcome::NotConfigured);
        }

        try {
            $createdLabel = $carrier->createLabel(
                new LabelRequest($context, $parcelOption, $receiver, self::getOrderNumber($orderItem), $withReturnLabel)
            );
        } catch (CarrierException $exception) {
            return new ShippingLabelResult(ShippingLabelOutcome::CarrierError, carrierErrorMessage: $exception->getMessage());
        }

        $shippingLabels = [
            $this->store($orderItem, $carrier, ShippingLabelType::Shipping, $createdLabel, $shipmentUid, $parcelOption->title, $orderChangeContext),
        ];
        if ($createdLabel->returnLabel !== null) {
            $shippingLabels[] = $this->store($orderItem, $carrier, ShippingLabelType::Return, $createdLabel->returnLabel, $shipmentUid, $parcelOption->title, $orderChangeContext);
        }
        $this->shipmentRepository->changeTracking($shipmentUid, $carrier->getTitle(), $createdLabel->trackingNumber, $createdLabel->trackingUrl);

        return new ShippingLabelResult(ShippingLabelOutcome::Created, $shippingLabels, returnLabelErrorMessage: $createdLabel->returnLabelErrorMessage);
    }

    public function createReturnLabel(
        Item $orderItem,
        string $carrierIdentifier,
        ?int $shippingLabelUidOfSentParcel = null,
        ?int $reversalUid = null,
        ?OrderChangeContext $orderChangeContext = null
    ): ShippingLabelResult {
        $orderChangeContext ??= $this->orderChangeContextFactory->fromRequest();

        $reversal = $reversalUid === null ? null : $this->reversalRepository->findByUid($reversalUid);
        if ($reversalUid !== null && ($reversal === null || $reversal->orderItemUid !== $orderItem->getUid() || $reversal->type !== ReversalType::Return)) {
            return new ShippingLabelResult(ShippingLabelOutcome::NotFound);
        }
        if ($reversal !== null && $reversal->isFinal()) {
            return new ShippingLabelResult(ShippingLabelOutcome::ReturnCompleted);
        }
        if ($reversal !== null && $this->shippingLabelRepository->findActiveReturnLabelOfReversal($reversal->uid) !== null) {
            return new ShippingLabelResult(ShippingLabelOutcome::ReturnAlreadyLabeled);
        }

        $shippingLabel = match (true) {
            $shippingLabelUidOfSentParcel !== null => $this->shippingLabelRepository->findByUid($shippingLabelUidOfSentParcel),
            $reversal !== null => $this->findShippingLabelOfSingleShipmentOfReturnedProducts($reversal),
            default => null,
        };
        if ($shippingLabelUidOfSentParcel !== null && ($shippingLabel === null || $shippingLabel->orderItemUid !== $orderItem->getUid())) {
            return new ShippingLabelResult(ShippingLabelOutcome::NotFound);
        }
        $carrier = $this->carrierRegistry->findCarrier($shippingLabel->carrier ?? $carrierIdentifier);
        if ($carrier === null) {
            return new ShippingLabelResult(ShippingLabelOutcome::NotFound);
        }
        $sender = $this->findLabelAddressOfCustomer($orderItem);
        if (!$sender instanceof LabelAddress) {
            return new ShippingLabelResult($sender);
        }
        $context = $this->findContext($orderItem, $carrier);
        if ($context === null) {
            return new ShippingLabelResult(ShippingLabelOutcome::NotConfigured);
        }

        try {
            $createdLabel = $carrier->createReturnLabel(
                new ReturnLabelRequest(
                    $context,
                    $sender,
                    self::getOrderNumber($orderItem),
                    $shippingLabel?->trackingNumber,
                    $shippingLabel?->carrierReference
                )
            );
        } catch (CarrierException $exception) {
            return new ShippingLabelResult(ShippingLabelOutcome::CarrierError, carrierErrorMessage: $exception->getMessage());
        }

        return new ShippingLabelResult(
            ShippingLabelOutcome::Created,
            [$this->store($orderItem, $carrier, ShippingLabelType::Return, $createdLabel, $shippingLabel?->shipmentUid, '', $orderChangeContext, $reversal?->uid)]
        );
    }

    public function cancel(Item $orderItem, int $shippingLabelUid, ?OrderChangeContext $orderChangeContext = null): ShippingLabelResult
    {
        $orderChangeContext ??= $this->orderChangeContextFactory->fromRequest();

        $shippingLabel = $this->shippingLabelRepository->findByUid($shippingLabelUid);
        if ($shippingLabel === null || $shippingLabel->orderItemUid !== $orderItem->getUid() || !$shippingLabel->isActive()) {
            return new ShippingLabelResult(ShippingLabelOutcome::NotFound);
        }

        $status = ShippingLabelStatus::VoidedInShop;
        $carrier = $this->carrierRegistry->findCarrier($shippingLabel->carrier);
        $context = $carrier === null ? null : $this->findContext($orderItem, $carrier);
        if ($carrier !== null && $context !== null) {
            $cancelRequest = new CancelRequest($context, $shippingLabel->isReturnLabel(), $shippingLabel->trackingNumber, $shippingLabel->carrierReference);
            if ($carrier->canCancel($cancelRequest)) {
                try {
                    $carrier->cancel($cancelRequest);
                } catch (CarrierException $exception) {
                    return new ShippingLabelResult(ShippingLabelOutcome::CarrierError, carrierErrorMessage: $exception->getMessage());
                }
                $status = ShippingLabelStatus::CanceledAtCarrier;
            }
        }

        $this->shippingLabelRepository->changeStatus($shippingLabelUid, $status);
        $this->addOrderChange($shippingLabel, ShippingLabelStatus::Created, $status, $orderChangeContext);
        if (!$shippingLabel->isReturnLabel() && $shippingLabel->shipmentUid !== null) {
            $this->clearTrackingOfShipment($shippingLabel->shipmentUid, $shippingLabel->trackingNumber);
        }

        return new ShippingLabelResult(
            $status === ShippingLabelStatus::CanceledAtCarrier ? ShippingLabelOutcome::CanceledAtCarrier : ShippingLabelOutcome::VoidedInShop,
            [$shippingLabel]
        );
    }

    private function findShippingLabelOfSingleShipmentOfReturnedProducts(Reversal $reversal): ?ShippingLabel
    {
        $returnedOrderProductUids = array_map(
            static fn (ReversalProduct $reversalProduct): int => $reversalProduct->orderProductUid,
            $reversal->products
        );

        $shipmentUids = [];
        foreach ($this->shipmentRepository->findByOrderItem($reversal->orderItemUid) as $shipment) {
            if ($shipment->status === ShipmentStatus::CANCELED) {
                continue;
            }
            foreach ($shipment->products as $shipmentProduct) {
                if (in_array($shipmentProduct->orderProductUid, $returnedOrderProductUids, true)) {
                    $shipmentUids[] = $shipment->uid;
                    break;
                }
            }
        }

        return count($shipmentUids) === 1 ? $this->shippingLabelRepository->findActiveShippingLabelOfShipment($shipmentUids[0]) : null;
    }

    private function store(
        Item $orderItem,
        CarrierInterface $carrier,
        ShippingLabelType $type,
        CreatedLabel $createdLabel,
        ?int $shipmentUid,
        string $parcelOptionTitle,
        OrderChangeContext $orderChangeContext,
        ?int $reversalUid = null
    ): ShippingLabel {
        $shippingLabel = new ShippingLabel(
            orderItemUid: (int) $orderItem->getUid(),
            type: $type,
            status: ShippingLabelStatus::Created,
            carrier: $carrier->getIdentifier(),
            trackingNumber: $createdLabel->trackingNumber,
            shipmentUid: $shipmentUid,
            parcelOptionTitle: $parcelOptionTitle,
            carrierReference: $createdLabel->carrierReference,
            reversalUid: $reversalUid,
        );
        $storedShippingLabel = $this->shippingLabelRepository->findByUid($this->shippingLabelRepository->add($shippingLabel, $createdLabel->documents))
            ?? throw new RuntimeException('The stored shipping label could not be found.', 1796900010);
        $this->addOrderChange($storedShippingLabel, null, ShippingLabelStatus::Created, $orderChangeContext);

        return $storedShippingLabel;
    }

    private function addOrderChange(ShippingLabel $shippingLabel, ?ShippingLabelStatus $oldStatus, ShippingLabelStatus $newStatus, OrderChangeContext $orderChangeContext): void
    {
        $this->orderChangeRepository->add(
            new OrderChange(
                orderItem: $shippingLabel->orderItemUid,
                type: OrderChangeType::SHIPPING_LABEL,
                oldValue: $oldStatus->value ?? '',
                newValue: $newStatus->value,
                date: $orderChangeContext->date,
                source: $orderChangeContext->source,
                backendUser: $orderChangeContext->backendUserUid,
                initiator: $orderChangeContext->initiator,
                subject: $shippingLabel->getOrderChangeSubject(),
                data: [
                    'labelType' => $shippingLabel->type->value,
                    'carrier' => $shippingLabel->carrier,
                    'trackingNumber' => $shippingLabel->trackingNumber,
                ],
            )
        );
    }

    private function clearTrackingOfShipment(int $shipmentUid, string $trackingNumber): void
    {
        $shipment = $this->shipmentRepository->findByUid($shipmentUid);
        if ($shipment !== null && $shipment->trackingNumber === $trackingNumber) {
            $this->shipmentRepository->changeTracking($shipment->uid, '', '', '');
        }
    }

    private function findContext(Item $orderItem, CarrierInterface $carrier): ?LabelContext
    {
        try {
            $context = new LabelContext($this->siteFinder->getSiteByPageId((int) $orderItem->getPid()));
        } catch (SiteNotFoundException) {
            return null;
        }

        return $carrier->isConfigured($context) ? $context : null;
    }

    private function findLabelAddressOfCustomer(Item $orderItem): LabelAddress|ShippingLabelOutcome
    {
        $orderAddress = $orderItem->getShippingAddress() ?? $orderItem->getBillingAddress();
        if ($orderAddress === null) {
            return ShippingLabelOutcome::MissingAddress;
        }
        $country = $this->countryProvider->getByIsoCode($orderAddress->getCountry());
        if ($country === null) {
            return ShippingLabelOutcome::UnknownCountry;
        }

        return LabelAddress::fromOrderAddress($orderAddress, $country);
    }

    private static function getOrderNumber(Item $orderItem): string
    {
        return (string) ($orderItem->getOrderNumber() ?? $orderItem->getUid());
    }
}
