<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Log\LogServiceInterface;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Model\Order\Shipping;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\RemainingShipmentFactory;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

class ShippingController extends AbstractStatusController
{
    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        private readonly Features $features,
        private readonly RemainingShipmentFactory $remainingShipmentFactory,
        private readonly ShipmentCreationService $shipmentCreationService,
        private readonly OrderChangeContextFactory $orderChangeContextFactory,
    ) {
        parent::__construct($statusChangeService, $logService);
    }

    /**
     * @param string $status the new status
     * @param string $fromStatus the status shown in the form, the status is only changed if the order still has it
     */
    public function updateAction(
        #[IgnoreValidation]
        Shipping $shipping,
        string $status = '',
        string $fromStatus = ''
    ): ResponseInterface {
        $orderItem = $shipping->getItem();
        if (
            $orderItem instanceof Item
            && $status === ShippingStatus::SHIPPED
            && $fromStatus !== ShippingStatus::SHIPPED
            && $this->features->isFeatureEnabled(FulfillmentFeatureToggle::NAME)
        ) {
            return $this->shipAllCountsAvailableForShipment($orderItem, $shipping);
        }

        return $this->changeStatus($shipping, $status, $fromStatus, 'shipping');
    }

    /**
     * The shipping status of the order is derived from the shipments, so it
     * is shipped by a shipment, like shops without partial deliveries expect.
     */
    private function shipAllCountsAvailableForShipment(Item $orderItem, Shipping $shipping): ResponseInterface
    {
        $shipment = $this->remainingShipmentFactory->createWithAllCountsAvailableForShipment(
            (int) $orderItem->getUid(),
            ShipmentStatus::SHIPPED
        );
        if ($shipment === null) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.update_shipping_action.nothing_available_for_shipment'),
                '',
                ContextualFeedbackSeverity::WARNING
            );

            return $this->redirectToOrder($orderItem);
        }

        $result = $this->shipmentCreationService->create($shipment, $this->orderChangeContextFactory->fromRequest($this->request));
        if (!$result->isCreated()) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_shipment_action.quantity_exceeded'),
                '',
                ContextualFeedbackSeverity::WARNING
            );

            return $this->redirectToOrder($orderItem);
        }

        $this->addFlashMessage(self::translate('tx_cart.controller.order.action.create_shipment_action.success'));
        $shippingStatusChange = $result->shippingStatusChange;
        if ($shippingStatusChange !== null) {
            $this->reportStatusChangeOfService(
                $shippingStatusChange,
                $shipping,
                $shippingStatusChange->orderChange->newValue ?? ShippingStatus::SHIPPED,
                'shipping'
            );
        }

        return $this->redirectToOrder($orderItem);
    }
}
