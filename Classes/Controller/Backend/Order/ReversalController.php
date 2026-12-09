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
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProductChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

/**
 * @internal
 */
final class ReversalController extends AbstractFulfillmentController
{
    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        Features $features,
        OrderChangeContextFactory $orderChangeContextFactory,
        private readonly ReversalRepository $reversalRepository,
        private readonly ReversalCreationService $reversalCreationService,
        private readonly ReversalStatusChangeService $reversalStatusChangeService,
        private readonly ReversalProductChangeService $reversalProductChangeService,
    ) {
        parent::__construct($statusChangeService, $logService, $features, $orderChangeContextFactory);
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

        $reversalType = ReversalType::tryFrom($type);
        if ($reversalType === null) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_reversal_action.invalid', ['Unknown type "' . $type . '".']),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $reversalProducts = self::createReversalProducts(
            $reversalType,
            $countsByOrderProductUid,
            $restockByOrderProductUid,
            $conditionsByOrderProductUid
        );
        if ($reversalProducts === []) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_reversal_action.no_products'),
                '',
                ContextualFeedbackSeverity::WARNING
            );

            return $this->redirectToOrder($orderItem);
        }

        $reversal = new Reversal(
            orderItemUid: (int) $orderItem->getUid(),
            type: $reversalType,
            status: $reversalType === ReversalType::Cancellation ? CancellationStatus::ACCEPTED : $status,
            products: $reversalProducts,
            reason: trim($reason),
            returnNumber: trim($returnNumber),
            overrideReason: trim($overrideReason),
            note: trim($note),
        );

        try {
            $result = $this->reversalCreationService->create($reversal, $this->createOrderChangeContext());
        } catch (InvalidArgumentException $exception) {
            $this->addFlashMessage(
                self::translate('tx_cart.controller.order.action.create_reversal_action.invalid', [$exception->getMessage()]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $this->reportReversalCreation($result, $reversalType, $orderItem);
        $this->reportShippingStatusChange($result->shippingStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    public function updateAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $reversal = 0,
        string $status = '',
        string $fromStatus = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedReversal = $this->findReversalOfOrder($reversal, $orderItem);
        if ($storedReversal === null) {
            return $this->redirectToOrder($orderItem);
        }

        $result = $this->reversalStatusChangeService->change($storedReversal, $status, $fromStatus, $this->createOrderChangeContext());

        $this->addFlashMessagesOfStatusChange(
            $result->reversalStatusChange,
            $status,
            'tx_cart.controller.order.action.update_reversal_action.'
        );
        $this->reportShippingStatusChange($result->shippingStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    /**
     * @param array<array-key, mixed> $restockByReversalProductUid
     * @param array<array-key, mixed> $conditionsByReversalProductUid
     */
    public function updateProductsAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $reversal = 0,
        string $fromStatus = '',
        array $restockByReversalProductUid = [],
        array $conditionsByReversalProductUid = []
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedReversal = $this->findReversalOfOrder($reversal, $orderItem);
        if ($storedReversal === null) {
            return $this->redirectToOrder($orderItem);
        }

        $reversalProducts = [];
        foreach ($storedReversal->products as $storedReversalProduct) {
            $reversalProducts[] = new ReversalProduct(
                orderProductUid: $storedReversalProduct->orderProductUid,
                count: $storedReversalProduct->count,
                isRestocked: self::isChecked($restockByReversalProductUid, $storedReversalProduct->uid),
                condition: $storedReversal->type === ReversalType::Return
                    ? self::findCondition($conditionsByReversalProductUid, $storedReversalProduct->uid)
                    : null,
                uid: $storedReversalProduct->uid,
            );
        }

        $result = $this->reversalProductChangeService->change($storedReversal, $reversalProducts, $fromStatus, $this->createOrderChangeContext());

        $this->addFlashMessagesOfStatusChange(
            $result,
            $fromStatus,
            'tx_cart.controller.order.action.update_reversal_products_action.'
        );

        return $this->redirectToOrder($orderItem);
    }

    private function findReversalOfOrder(int $reversalUid, Item $orderItem): ?Reversal
    {
        $reversal = $this->reversalRepository->findByUid($reversalUid);
        if ($reversal !== null && $reversal->orderItemUid === $orderItem->getUid()) {
            return $reversal;
        }

        $this->addFlashMessage(
            self::translate('tx_cart.controller.order.action.update_reversal_action.not_found'),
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
     * @return list<ReversalProduct>
     */
    private static function createReversalProducts(
        ReversalType $reversalType,
        array $countsByOrderProductUid,
        array $restockByOrderProductUid,
        array $conditionsByOrderProductUid
    ): array {
        $reversalProducts = [];
        foreach ($countsByOrderProductUid as $orderProductUid => $count) {
            if (!is_numeric($orderProductUid) || !is_numeric($count) || (int) $count <= 0) {
                continue;
            }
            $reversalProducts[] = new ReversalProduct(
                orderProductUid: (int) $orderProductUid,
                count: (int) $count,
                isRestocked: self::isChecked($restockByOrderProductUid, (int) $orderProductUid),
                condition: $reversalType === ReversalType::Return
                    ? self::findCondition($conditionsByOrderProductUid, (int) $orderProductUid)
                    : null,
            );
        }

        return $reversalProducts;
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

    private function reportReversalCreation(ReversalCreationResult $result, ReversalType $reversalType, Item $orderItem): void
    {
        $labelPrefix = 'tx_cart.controller.order.action.create_reversal_action.';

        match ($result->outcome) {
            ReversalCreationOutcome::Created => $this->addFlashMessage(
                self::translate($labelPrefix . 'success.' . $reversalType->value)
            ),
            ReversalCreationOutcome::QuantityExceeded => $this->addFlashMessage(
                self::translate(
                    $labelPrefix . 'quantity_exceeded_for_products',
                    [implode(', ', self::findProductTitles($orderItem, $result->exceededOrderProductUids))]
                ),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
            ReversalCreationOutcome::Vetoed => $this->addFlashMessage(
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
