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
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentProduct;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentRepository;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentStatusChangeService;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

final class ShipmentController extends AbstractStatusController
{
    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        private readonly Features $features,
        private readonly ShipmentRepository $shipmentRepository,
        private readonly ShipmentCreationService $shipmentCreationService,
        private readonly ShipmentStatusChangeService $shipmentStatusChangeService,
    ) {
        parent::__construct($statusChangeService, $logService);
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
            $result = $this->shipmentCreationService->create($shipment, request: $this->request);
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
        string $fromStatus = ''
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

        $result = $this->shipmentStatusChangeService->change($storedShipment, $status, $fromStatus, request: $this->request);

        $this->addFlashMessagesOfStatusChange(
            $result->shipmentStatusChange,
            $status,
            'tx_cart.controller.order.action.update_shipment_action.'
        );
        $this->reportShippingStatusChange($result->shippingStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    private function isFulfillmentEnabled(): bool
    {
        if ($this->features->isFeatureEnabled(FulfillmentFeatureToggle::NAME)) {
            return true;
        }

        $this->addFlashMessage(
            self::translate('tx_cart.controller.order.action.shipment.fulfillment_disabled'),
            '',
            ContextualFeedbackSeverity::ERROR
        );

        return false;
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

    private function reportShippingStatusChange(?StatusChangeResult $shippingStatusChange, Item $orderItem): void
    {
        $shipping = $orderItem->getShipping();
        if ($shippingStatusChange === null || $shipping === null) {
            return;
        }

        $this->reportStatusChangeOfService(
            $shippingStatusChange,
            $shipping,
            $shippingStatusChange->orderChange->newValue ?? '',
            'shipping'
        );
    }

    /**
     * @param list<int> $orderProductUids
     *
     * @return list<string>
     */
    private static function findProductTitles(Item $orderItem, array $orderProductUids): array
    {
        $titles = [];
        foreach ($orderItem->getProducts() as $orderProduct) {
            if (in_array($orderProduct->getUid(), $orderProductUids, true)) {
                $titles[] = $orderProduct->getTitle();
            }
        }

        return $titles;
    }
}
