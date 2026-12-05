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
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturn;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnCreationOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProduct;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProductChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnRepository;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

final class OrderReturnController extends AbstractFulfillmentController
{
    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        Features $features,
        private readonly OrderReturnRepository $orderReturnRepository,
        private readonly OrderReturnCreationService $orderReturnCreationService,
        private readonly OrderReturnStatusChangeService $orderReturnStatusChangeService,
        private readonly OrderReturnProductChangeService $orderReturnProductChangeService,
    ) {
        parent::__construct($statusChangeService, $logService, $features);
    }

    /**
     * A cancellation created in the backend takes effect immediately, it is
     * created as accepted.
     *
     * @param array<array-key, mixed> $countsByOrderProductUid
     * @param array<array-key, mixed> $restockByOrderProductUid
     * @param array<array-key, mixed> $conditionsByOrderProductUid
     */
    public function createAction(
        #[IgnoreValidation]
        Item $orderItem,
        string $type = '',
        array $countsByOrderProductUid = [],
        array $restockByOrderProductUid = [],
        array $conditionsByOrderProductUid = [],
        string $status = '',
        string $returnNumber = '',
        string $reason = '',
        string $note = '',
        string $overrideReason = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $orderReturnType = OrderReturnType::tryFrom($type);
        if ($orderReturnType === null) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_order_return_action.invalid', ['Unknown type "' . $type . '".']),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $orderReturnProducts = self::createOrderReturnProducts(
            $orderReturnType,
            $countsByOrderProductUid,
            $restockByOrderProductUid,
            $conditionsByOrderProductUid
        );
        if ($orderReturnProducts === []) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_order_return_action.no_products'),
                '',
                ContextualFeedbackSeverity::WARNING
            );

            return $this->redirectToOrder($orderItem);
        }

        $orderReturn = new OrderReturn(
            orderItemUid: (int) $orderItem->getUid(),
            type: $orderReturnType,
            status: $orderReturnType === OrderReturnType::Cancellation ? CancellationStatus::ACCEPTED : $status,
            products: $orderReturnProducts,
            reason: trim($reason),
            returnNumber: trim($returnNumber),
            overrideReason: trim($overrideReason),
            note: trim($note),
        );

        try {
            $result = $this->orderReturnCreationService->create($orderReturn, request: $this->request);
        } catch (InvalidArgumentException $exception) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_order_return_action.invalid', [$exception->getMessage()]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $this->reportOrderReturnCreation($result, $orderReturnType, $orderItem);
        $this->reportShippingStatusChange($result->shippingStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    public function updateAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $orderReturn = 0,
        string $status = '',
        string $fromStatus = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedOrderReturn = $this->findOrderReturnOfOrder($orderReturn, $orderItem);
        if ($storedOrderReturn === null) {
            return $this->redirectToOrder($orderItem);
        }

        $result = $this->orderReturnStatusChangeService->change($storedOrderReturn, $status, $fromStatus, request: $this->request);

        $this->addFlashMessagesOfStatusChange(
            $result->orderReturnStatusChange,
            $status,
            'tx_cart.controller.order.action.update_order_return_action.'
        );
        $this->reportShippingStatusChange($result->shippingStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    /**
     * @param array<array-key, mixed> $restockByOrderReturnProductUid
     * @param array<array-key, mixed> $conditionsByOrderReturnProductUid
     */
    public function updateProductsAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $orderReturn = 0,
        string $fromStatus = '',
        array $restockByOrderReturnProductUid = [],
        array $conditionsByOrderReturnProductUid = []
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedOrderReturn = $this->findOrderReturnOfOrder($orderReturn, $orderItem);
        if ($storedOrderReturn === null) {
            return $this->redirectToOrder($orderItem);
        }

        $orderReturnProducts = [];
        foreach ($storedOrderReturn->products as $storedOrderReturnProduct) {
            $orderReturnProducts[] = new OrderReturnProduct(
                orderProductUid: $storedOrderReturnProduct->orderProductUid,
                count: $storedOrderReturnProduct->count,
                isRestocked: self::isChecked($restockByOrderReturnProductUid, $storedOrderReturnProduct->uid),
                condition: $storedOrderReturn->type === OrderReturnType::Return
                    ? self::findCondition($conditionsByOrderReturnProductUid, $storedOrderReturnProduct->uid)
                    : null,
                uid: $storedOrderReturnProduct->uid,
            );
        }

        $result = $this->orderReturnProductChangeService->change($storedOrderReturn, $orderReturnProducts, $fromStatus, request: $this->request);

        $this->addFlashMessagesOfStatusChange(
            $result,
            $fromStatus,
            'tx_cart.controller.order.action.update_order_return_products_action.'
        );

        return $this->redirectToOrder($orderItem);
    }

    private function findOrderReturnOfOrder(int $orderReturnUid, Item $orderItem): ?OrderReturn
    {
        $orderReturn = $this->orderReturnRepository->findByUid($orderReturnUid);
        if ($orderReturn !== null && $orderReturn->orderItemUid === $orderItem->getUid()) {
            return $orderReturn;
        }

        $this->addFlashMessage(
            self::translate('tx_cart.controller.order.action.update_order_return_action.not_found'),
            '',
            ContextualFeedbackSeverity::ERROR
        );

        return null;
    }

    /**
     * @param array<array-key, mixed> $countsByOrderProductUid
     * @param array<array-key, mixed> $restockByOrderProductUid
     * @param array<array-key, mixed> $conditionsByOrderProductUid
     *
     * @return list<OrderReturnProduct>
     */
    private static function createOrderReturnProducts(
        OrderReturnType $orderReturnType,
        array $countsByOrderProductUid,
        array $restockByOrderProductUid,
        array $conditionsByOrderProductUid
    ): array {
        $orderReturnProducts = [];
        foreach ($countsByOrderProductUid as $orderProductUid => $count) {
            if (!is_numeric($orderProductUid) || !is_numeric($count) || (int) $count <= 0) {
                continue;
            }
            $orderReturnProducts[] = new OrderReturnProduct(
                orderProductUid: (int) $orderProductUid,
                count: (int) $count,
                isRestocked: self::isChecked($restockByOrderProductUid, (int) $orderProductUid),
                condition: $orderReturnType === OrderReturnType::Return
                    ? self::findCondition($conditionsByOrderProductUid, (int) $orderProductUid)
                    : null,
            );
        }

        return $orderReturnProducts;
    }

    /**
     * @param array<array-key, mixed> $checkboxValuesByUid
     */
    private static function isChecked(array $checkboxValuesByUid, int $uid): bool
    {
        return (bool) ($checkboxValuesByUid[$uid] ?? false);
    }

    /**
     * @param array<array-key, mixed> $conditionsByUid
     */
    private static function findCondition(array $conditionsByUid, int $uid): ?ItemCondition
    {
        $condition = $conditionsByUid[$uid] ?? '';

        return is_string($condition) ? ItemCondition::tryFrom($condition) : null;
    }

    private function reportOrderReturnCreation(OrderReturnCreationResult $result, OrderReturnType $orderReturnType, Item $orderItem): void
    {
        $labelPrefix = 'tx_cart.controller.order.action.create_order_return_action.';

        match ($result->outcome) {
            OrderReturnCreationOutcome::Created => $this->addFlashMessage(
                self::translate($labelPrefix . 'success.' . $orderReturnType->value)
            ),
            OrderReturnCreationOutcome::QuantityExceeded => $this->addFlashMessage(
                self::translate(
                    $labelPrefix . 'quantity_exceeded_for_products',
                    [implode(', ', self::findProductTitles($orderItem, $result->exceededOrderProductUids))]
                ),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
            OrderReturnCreationOutcome::Vetoed => $this->addFlashMessage(
                self::translate($labelPrefix . 'vetoed', [$result->vetoReason]),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
        };

        // e.g. a product which could not be restocked, the cancellation or return is created anyway
        foreach ($result->errors as $error) {
            $this->addFlashMessage($error, '', ContextualFeedbackSeverity::ERROR);
        }
    }
}
