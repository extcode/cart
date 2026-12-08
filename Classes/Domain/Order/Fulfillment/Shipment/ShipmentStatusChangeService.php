<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Shipment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\OrderItemLock;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;
use Extcode\Cart\Domain\Order\Fulfillment\OrderShippingStatusUpdater;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\ServiceType;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterShipmentStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeShipmentStatusChangeEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * @internal
 */
final readonly class ShipmentStatusChangeService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ShipmentRepository $shipmentRepository,
        private OrderStatusRegistry $orderStatusRegistry,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
        private OrderShippingStatusUpdater $orderShippingStatusUpdater,
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private OrderProductQuantityCalculator $orderProductQuantityCalculator,
    ) {
    }

    /**
     * A shipped or delivered shipment is only changed back to a status which
     * is not shipped, e.g. open, if $isCorrection is true. The correction is
     * refused if returns of its products would exceed the shipped count.
     */
    public function change(
        Shipment $shipment,
        string $toStatus,
        string $fromStatus,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null,
        bool $isCorrection = false
    ): ShipmentStatusChangeResult {
        $source = $this->statusTransition->resolveSource($request, $source);

        if ($shipment->uid === 0) {
            throw new InvalidArgumentException('The status can only be changed for stored shipments.', 1795600020);
        }

        if (!$this->orderStatusRegistry->hasStatus(ServiceType::Shipment, $toStatus)) {
            return new ShipmentStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::UnknownStatus));
        }

        if ($toStatus === $fromStatus) {
            return new ShipmentStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::Unchanged));
        }

        $isCorrection = $isCorrection && ShipmentStatus::isCorrection($fromStatus, $toStatus);
        if (!self::isTransitionAllowed($fromStatus, $toStatus, $isCorrection)) {
            return new ShipmentStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::NotAllowed));
        }

        $backendUserUid = $this->statusTransition->getBackendUserUid();
        $beforeShipmentStatusChangeEvent = new BeforeShipmentStatusChangeEvent(
            $shipment,
            $fromStatus,
            $toStatus,
            $source,
            $initiator,
            $backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeShipmentStatusChangeEvent);
        if ($beforeShipmentStatusChangeEvent->isVetoed()) {
            return new ShipmentStatusChangeResult(
                new StatusChangeResult(StatusChangeOutcome::Vetoed, vetoReason: $beforeShipmentStatusChangeEvent->getVetoReason())
            );
        }

        $orderChange = new OrderChange(
            orderItem: $shipment->orderItemUid,
            type: OrderChangeType::SHIPMENT_STATUS,
            oldValue: $fromStatus,
            newValue: $toStatus,
            date: $this->statusTransition->getNow(),
            source: $source,
            backendUser: $backendUserUid,
            initiator: $initiator,
            subject: $shipment->getOrderChangeSubject(),
            data: $isCorrection ? ['correction' => true] : [],
        );
        $applyChange = fn (): StatusChangeResult => $this->statusTransition->apply(
            $orderChange,
            fn (string $fromStatus, string $toStatus, DateTimeImmutable $date): bool => $this->changeStoredStatusIfExpected($shipment, $fromStatus, $toStatus, $date),
            fn (): ?string => $this->shipmentRepository->findStatusByShipmentUid($shipment->uid),
        );

        $returnedOrderProductUids = [];
        $result = $isCorrection
            ? $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
                function () use ($shipment, $applyChange, &$returnedOrderProductUids): StatusChangeResult {
                    // a return created at the same time locks the order too
                    $this->orderItemLock->lock($shipment->orderItemUid);
                    $returnedOrderProductUids = $this->findOrderProductUidsReturnedMoreThanShippedWithout($shipment);

                    return $returnedOrderProductUids === []
                        ? $applyChange()
                        : new StatusChangeResult(StatusChangeOutcome::NotAllowed);
                }
            )
            : $applyChange();

        if ($result->orderChange === null) {
            return new ShipmentStatusChangeResult($result, returnedOrderProductUids: $returnedOrderProductUids);
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $afterShipmentStatusChangeEvent = new AfterShipmentStatusChangeEvent(
            $shipment->withStatusChangedAt($toStatus, $result->orderChange->date),
            $result->orderChange
        );
        $this->eventDispatcher->dispatch($afterShipmentStatusChangeEvent);
        if ($afterShipmentStatusChangeEvent->getErrors() !== []) {
            $result = new StatusChangeResult($result->outcome, $result->orderChange, errors: $afterShipmentStatusChangeEvent->getErrors());
        }

        return new ShipmentStatusChangeResult(
            $result,
            $this->orderShippingStatusUpdater->changeToDerivedStatus($shipment->orderItemUid, $initiator, $request, $source)
        );
    }

    private function changeStoredStatusIfExpected(Shipment $shipment, string $fromStatus, string $toStatus, DateTimeImmutable $date): bool
    {
        if (!$this->shipmentRepository->changeStatusIfExpected($shipment->uid, $fromStatus, $toStatus, $date)) {
            return false;
        }

        if (ShipmentStatus::isCorrection($fromStatus, $toStatus)) {
            $this->shipmentRepository->clearShippedDate($shipment->uid);

            return true;
        }

        $shipmentWithNewStatus = $shipment->withStatusChangedAt($toStatus, $date);
        if ($shipmentWithNewStatus->shippedDate !== null) {
            $this->shipmentRepository->setShippedDateIfEmpty($shipment->uid, $shipmentWithNewStatus->shippedDate);
        }

        return true;
    }

    /**
     * @return list<int>
     */
    private function findOrderProductUidsReturnedMoreThanShippedWithout(Shipment $shipment): array
    {
        $orderProductQuantities = $this->orderProductQuantityCalculator->calculateForOrderItem($shipment->orderItemUid);

        $returnedOrderProductUids = [];
        foreach ($shipment->products as $shipmentProduct) {
            $orderProductQuantity = $orderProductQuantities->findByOrderProductUid($shipmentProduct->orderProductUid);
            if (
                $orderProductQuantity !== null
                && $orderProductQuantity->shippedCount - $shipmentProduct->count < $orderProductQuantity->countInUnrejectedReturns
            ) {
                $returnedOrderProductUids[] = $shipmentProduct->orderProductUid;
            }
        }

        return array_values(array_unique($returnedOrderProductUids));
    }

    private static function isTransitionAllowed(string $fromStatus, string $toStatus, bool $isCorrection): bool
    {
        if ($fromStatus === ShipmentStatus::CANCELED) {
            return false;
        }

        if ($toStatus === ShipmentStatus::CANCELED) {
            return !ShipmentStatus::isShipped($fromStatus);
        }

        return !ShipmentStatus::isCorrection($fromStatus, $toStatus) || $isCorrection;
    }
}
