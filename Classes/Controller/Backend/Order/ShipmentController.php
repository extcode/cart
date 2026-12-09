<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Controller\Backend\Order\Form\ShipmentForm;
use Extcode\Cart\Controller\Backend\Order\Form\ShipmentStatusForm;
use Extcode\Cart\Domain\Log\LogServiceInterface;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatusChangeService;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

/**
 * @internal
 */
final class ShipmentController extends AbstractFulfillmentController
{
    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        Features $features,
        OrderChangeContextFactory $orderChangeContextFactory,
        private readonly ShipmentRepository $shipmentRepository,
        private readonly ShipmentCreationService $shipmentCreationService,
        private readonly ShipmentStatusChangeService $shipmentStatusChangeService,
    ) {
        parent::__construct($statusChangeService, $logService, $features, $orderChangeContextFactory);
    }

    public function createAction(
        #[IgnoreValidation]
        Item $orderItem,
        ShipmentForm $shipmentForm
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $shipment = $shipmentForm->createShipment((int) $orderItem->getUid());
        if ($shipment->products === []) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_shipment_action.no_products'),
                '',
                ContextualFeedbackSeverity::WARNING
            );

            return $this->redirectToOrder($orderItem);
        }

        if (!$shipmentForm->hasValidTrackingUrl()) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_shipment_action.invalid_tracking_url', [$shipment->trackingUrl]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        try {
            $result = $this->shipmentCreationService->create($shipment, $this->createOrderChangeContext());
        } catch (InvalidArgumentException $exception) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_shipment_action.invalid', [$exception->getMessage()]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $this->reportShipmentCreation($result, $orderItem);
        $this->reportShippingStatusChange($result->shippingStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    public function updateAction(
        #[IgnoreValidation]
        Item $orderItem,
        ShipmentStatusForm $shipmentStatusForm
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedShipment = $this->shipmentRepository->findByUid($shipmentStatusForm->shipment);
        if ($storedShipment === null || $storedShipment->orderItemUid !== $orderItem->getUid()) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.update_shipment_action.not_found'),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $status = $shipmentStatusForm->status;
        $fromStatus = $shipmentStatusForm->fromStatus;
        $isConfirmed = $shipmentStatusForm->isCorrectionConfirmed(self::getCorrectionConfirmation($orderItem));
        $result = $this->shipmentStatusChangeService->change(
            $storedShipment,
            $status,
            $fromStatus,
            $this->createOrderChangeContext(),
            isCorrection: $isConfirmed
        );

        $labelPrefix = 'tx_cart.controller.order.action.update_shipment_action.';
        if ($result->returnedOrderProductUids !== []) {
            $this->addFlashMessage(
                self::translate(
                    $labelPrefix . 'correction_returned_products',
                    [implode(', ', self::findProductTitles($orderItem, $result->returnedOrderProductUids))]
                ),
                '',
                ContextualFeedbackSeverity::WARNING
            );
        } elseif (!$isConfirmed && $result->shipmentStatusChange->outcome === StatusChangeOutcome::NotAllowed && ShipmentStatus::isCorrection($fromStatus, $status)) {
            $this->addFlashMessage(
                self::translate($labelPrefix . 'correction_not_confirmed', [$status]),
                '',
                ContextualFeedbackSeverity::WARNING
            );
        } else {
            $this->addFlashMessagesOfStatusChange($result->shipmentStatusChange, $status, $labelPrefix);
        }
        $this->reportShippingStatusChange($result->shippingStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    /**
     * The editor enters it to confirm the correction of a shipped shipment.
     */
    public static function getCorrectionConfirmation(Item $orderItem): string
    {
        $orderNumber = (string) $orderItem->getOrderNumber();

        return $orderNumber !== '' ? $orderNumber : (string) $orderItem->getUid();
    }

    private function reportShipmentCreation(ShipmentCreationResult $result, Item $orderItem): void
    {
        if ($result->isCreated()) {
            $this->addFlashMessage(self::translate('tx_cart.controller.order.action.create_shipment_action.success'));

            return;
        }

        $this->addFlashMessage(
            self::translate(
                'tx_cart.controller.order.action.create_shipment_action.quantity_exceeded_for_products',
                [implode(', ', self::findProductTitles($orderItem, $result->exceededOrderProductUids))]
            ),
            '',
            ContextualFeedbackSeverity::WARNING
        );
    }
}
