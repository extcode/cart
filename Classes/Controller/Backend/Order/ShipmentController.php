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
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentProduct;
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

    /**
     * @param array<array-key, mixed> $countsByOrderProductUid
     */
    public function createAction(
        #[IgnoreValidation]
        Item $orderItem,
        array $countsByOrderProductUid = [],
        string $status = ShipmentStatus::OPEN,
        string $carrier = '',
        string $trackingNumber = '',
        string $trackingUrl = '',
        string $note = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $shipmentProducts = self::createShipmentProducts($countsByOrderProductUid);
        if ($shipmentProducts === []) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_shipment_action.no_products'),
                '',
                ContextualFeedbackSeverity::WARNING
            );

            return $this->redirectToOrder($orderItem);
        }

        $trackingUrl = trim($trackingUrl);
        if ($trackingUrl !== '' && !self::isHttpUrl($trackingUrl)) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_shipment_action.invalid_tracking_url', [$trackingUrl]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $shipment = new Shipment(
            orderItemUid: (int) $orderItem->getUid(),
            status: $status,
            products: $shipmentProducts,
            carrier: trim($carrier),
            trackingNumber: trim($trackingNumber),
            trackingUrl: $trackingUrl,
            note: trim($note),
        );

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
        int $shipment = 0,
        string $status = '',
        string $fromStatus = '',
        string $correctionConfirmation = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedShipment = $this->shipmentRepository->findByUid($shipment);
        if ($storedShipment === null || $storedShipment->orderItemUid !== $orderItem->getUid()) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.update_shipment_action.not_found'),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $isConfirmed = trim($correctionConfirmation) === self::getCorrectionConfirmation($orderItem);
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

    // the tracking URL is rendered as link, e.g. a javascript: URL must not get there
    private static function isHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(mb_strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /**
     * @param array<array-key, mixed> $countsByOrderProductUid
     *
     * @return list<ShipmentProduct>
     */
    private static function createShipmentProducts(array $countsByOrderProductUid): array
    {
        $shipmentProducts = [];
        foreach ($countsByOrderProductUid as $orderProductUid => $count) {
            if (!is_numeric($orderProductUid) || !is_numeric($count) || (int) $count <= 0) {
                continue;
            }
            $shipmentProducts[] = new ShipmentProduct(orderProductUid: (int) $orderProductUid, count: (int) $count);
        }

        return $shipmentProducts;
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
