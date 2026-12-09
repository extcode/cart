<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Controller\Backend\Order\Form\RefundForm;
use Extcode\Cart\Domain\Log\LogServiceInterface;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundCreationOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundExecutionOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundExecutionResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundExecutionService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundProviderCollector;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundSuggestion;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundableOrder;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundableOrderLoader;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\ServiceType;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

/**
 * Creates a refund in two steps: the new action shows the suggested lines as
 * form, the editor changes them and the create action creates the refund.
 *
 * @internal
 */
final class RefundController extends AbstractFulfillmentController
{
    private const LABEL_PREFIX = 'tx_cart.controller.order.action.';

    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        Features $features,
        OrderChangeContextFactory $orderChangeContextFactory,
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly PageRenderer $pageRenderer,
        private readonly OrderStatusRegistry $orderStatusRegistry,
        private readonly RefundRepository $refundRepository,
        private readonly ReversalRepository $reversalRepository,
        private readonly RefundableOrderLoader $refundableOrderLoader,
        private readonly RefundSuggestion $refundSuggestion,
        private readonly RefundCreationService $refundCreationService,
        private readonly RefundStatusChangeService $refundStatusChangeService,
        private readonly ComponentFactory $componentFactory,
        private readonly OrderProductQuantityCalculator $orderProductQuantityCalculator,
        private readonly RefundProviderCollector $refundProviderCollector,
        private readonly RefundExecutionService $refundExecutionService,
    ) {
        parent::__construct($statusChangeService, $logService, $features, $orderChangeContextFactory);
    }

    /**
     * Without counts, everything canceled or returned which is not refunded
     * yet is suggested, usually the whole refund in one go.
     *
     * @param array<array-key, mixed> $countsByOrderProductUid
     */
    public function newAction(
        #[IgnoreValidation]
        Item $orderItem,
        array $countsByOrderProductUid = [],
        string $amountMode = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $refundableOrder = $this->refundableOrderLoader->load((int) $orderItem->getUid());
        $counts = $countsByOrderProductUid === []
            ? $this->findRefundableCounts($refundableOrder)
            : self::filterCounts($countsByOrderProductUid);
        $amountMode = RefundForm::resolveAmountMode($amountMode, $orderItem->isNetCart());

        return $this->renderForm(
            $orderItem,
            RefundForm::fromSuggestion(
                $this->refundSuggestion->suggestForCounts((int) $orderItem->getUid(), $counts),
                $amountMode,
                $this->findReversalWithCounts($refundableOrder, $counts)
            ),
            $counts
        );
    }

    public function createAction(
        #[IgnoreValidation]
        Item $orderItem,
        RefundForm $refundForm
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $refundForm = $refundForm->normalize($orderItem->isNetCart());
        $refundProvider = $refundForm->refundProvider;
        $refundProviders = $this->refundProviderCollector->collect($orderItem);
        if ($refundProvider !== '' && !isset($refundProviders[$refundProvider])) {
            $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'execute_refund_action.unknown_provider', [$refundProvider]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->renderForm($orderItem, $refundForm);
        }

        $refundLines = $refundForm->createRefundLines($this->refundableOrderLoader->load((int) $orderItem->getUid()));
        if ($refundLines === []) {
            $this->addFlashMessage(self::translate(self::LABEL_PREFIX . 'create_refund_action.no_lines'), '', ContextualFeedbackSeverity::WARNING);

            return $this->renderForm($orderItem, $refundForm);
        }

        try {
            $result = $this->refundCreationService->create(
                $refundForm->createRefund((int) $orderItem->getUid(), $refundLines),
                $this->createOrderChangeContext()
            );
        } catch (InvalidArgumentException $exception) {
            $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'create_refund_action.invalid', [$exception->getMessage()]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->renderForm($orderItem, $refundForm);
        }

        $this->reportRefundCreation($result, $orderItem);
        if (!$result->isCreated()) {
            return $this->renderForm($orderItem, $refundForm);
        }
        $this->reportPaymentStatusChange($result->paymentStatusChange, $orderItem);
        if ($refundProvider !== '' && $result->refund !== null) {
            $this->executeRefund($result->refund, $orderItem, $refundProvider, $refundProviders[$refundProvider]);
        }

        return $this->redirectToOrder($orderItem);
    }

    public function executeAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $refund = 0,
        string $refundProvider = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedRefund = $this->refundRepository->findByUid($refund);
        if ($storedRefund === null || $storedRefund->orderItemUid !== $orderItem->getUid()) {
            $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'update_refund_action.not_found'),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $refundProviders = $this->refundProviderCollector->collect($orderItem);
        if (!isset($refundProviders[$refundProvider])) {
            $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'execute_refund_action.unknown_provider', [$refundProvider]),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $this->executeRefund($storedRefund, $orderItem, $refundProvider, $refundProviders[$refundProvider]);

        return $this->redirectToOrder($orderItem);
    }

    public function updateAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $refund = 0,
        string $status = '',
        string $fromStatus = ''
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedRefund = $this->refundRepository->findByUid($refund);
        if ($storedRefund === null || $storedRefund->orderItemUid !== $orderItem->getUid()) {
            $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'update_refund_action.not_found'),
                '',
                ContextualFeedbackSeverity::ERROR
            );

            return $this->redirectToOrder($orderItem);
        }

        $result = $this->refundStatusChangeService->change($storedRefund, $status, $fromStatus, $this->createOrderChangeContext());

        $this->addFlashMessagesOfStatusChange($result->refundStatusChange, $status, self::LABEL_PREFIX . 'update_refund_action.');
        $this->reportPaymentStatusChange($result->paymentStatusChange, $orderItem);

        return $this->redirectToOrder($orderItem);
    }

    /**
     * @param null|array<int, int> $countsByOrderProductUid null for the counts of the product lines
     */
    private function renderForm(Item $orderItem, RefundForm $refundForm, ?array $countsByOrderProductUid = null): ResponseInterface
    {
        $refundableOrder = $this->refundableOrderLoader->load((int) $orderItem->getUid());
        $countsByOrderProductUid ??= $refundForm->getCountsOfProductLines();

        $moduleTemplate = $this->moduleTemplateFactory->create($this->request);
        // the messages of this request, e.g. why the refund was refused, are rendered without redirect
        $moduleTemplate->setFlashMessageQueue($this->getFlashMessageQueue());
        // reloading the page after a refused refund would submit the form again
        $moduleTemplate->getDocHeaderComponent()->disableAutomaticReloadButton();
        $moduleTemplate->getDocHeaderComponent()->getButtonBar()->addButton(
            $this->componentFactory->createCloseButton(
                $this->uriBuilder->reset()->uriFor('show', ['orderItem' => $orderItem], 'Backend\Order\Order')
            )
        );
        $this->pageRenderer->addCssFile('EXT:cart/Resources/Public/Stylesheets/Backend/style.css');
        $moduleTemplate->assignMultiple([
            'orderItem' => $orderItem,
            'refundForm' => $refundForm,
            'products' => $this->createOverview($refundableOrder, $countsByOrderProductUid),
            'suggestedGross' => $refundForm->getSuggestedGross(),
            'countsByOrderProductUid' => $countsByOrderProductUid,
            'taxClassOptions' => $refundableOrder->taxClassTitles,
            'statusOptions' => array_intersect_key(
                $this->orderStatusRegistry->getLocalizedLabels(ServiceType::Refund),
                [RefundStatus::PENDING => true, RefundStatus::REFUNDED => true]
            ),
            'paidAmount' => $refundableOrder->getPaidAmount(),
            'refundedGross' => $refundableOrder->getRefundedGross(),
            'refundProviderOptions' => self::createRefundProviderOptions($this->refundProviderCollector->collect($orderItem)),
        ]);

        return $moduleTemplate->renderResponse('Backend/Order/Refund/New');
    }

    /**
     * The canceled and returned counts which are not refunded yet.
     *
     * @return array<int, int>
     */
    private function findRefundableCounts(RefundableOrder $refundableOrder): array
    {
        $counts = [];
        foreach ($this->orderProductQuantityCalculator->calculateForOrderItem($refundableOrder->orderItemUid) as $quantity) {
            $count = $quantity->canceledCount + $quantity->returnedCount - $refundableOrder->getRefundedCount($quantity->orderProductUid);
            if ($count > 0) {
                $counts[$quantity->orderProductUid] = $count;
            }
        }

        return $counts;
    }

    /**
     * A refund of exactly the counts of one accepted cancellation or return
     * belongs to it.
     *
     * @param array<int, int> $countsByOrderProductUid
     */
    private function findReversalWithCounts(RefundableOrder $refundableOrder, array $countsByOrderProductUid): int
    {
        foreach ($this->reversalRepository->findByOrderItem($refundableOrder->orderItemUid) as $reversal) {
            if (!$reversal->isAccepted()) {
                continue;
            }
            $reversalCounts = [];
            foreach ($reversal->products as $reversalProduct) {
                $reversalCounts[$reversalProduct->orderProductUid] = ($reversalCounts[$reversalProduct->orderProductUid] ?? 0) + $reversalProduct->count;
            }
            ksort($reversalCounts);
            $counts = $countsByOrderProductUid;
            ksort($counts);
            if ($reversalCounts === $counts) {
                return $reversal->uid;
            }
        }

        return 0;
    }

    /**
     * @param array<int, int> $countsByOrderProductUid
     *
     * @return list<array<string, mixed>>
     */
    private function createOverview(RefundableOrder $refundableOrder, array $countsByOrderProductUid): array
    {
        $quantities = $this->orderProductQuantityCalculator->calculateForOrderItem($refundableOrder->orderItemUid);

        $overview = [];
        foreach ($refundableOrder->products as $product) {
            $quantity = $quantities->findByOrderProductUid($product->uid);
            $overview[] = [
                'uid' => $product->uid,
                'title' => $product->title,
                'orderedCount' => $product->count,
                'canceledCount' => $quantity->canceledCount ?? 0,
                'returnedCount' => $quantity->returnedCount ?? 0,
                'refundedCount' => $refundableOrder->getRefundedCount($product->uid),
                'gross' => $product->gross,
                'count' => $countsByOrderProductUid[$product->uid] ?? 0,
            ];
        }

        return $overview;
    }

    private function executeRefund(Refund $refund, Item $orderItem, string $refundProvider, string $refundProviderLabel): void
    {
        $result = $this->refundExecutionService->execute($refund, $orderItem, $refundProvider, $this->createOrderChangeContext());

        $this->reportRefundExecution($result, $refundProviderLabel);
        if ($result->refundStatusChange !== null) {
            $this->reportPaymentStatusChange($result->refundStatusChange->paymentStatusChange, $orderItem);
        }
    }

    private function reportRefundExecution(RefundExecutionResult $result, string $refundProviderLabel): void
    {
        $labelPrefix = self::LABEL_PREFIX . 'execute_refund_action.';

        match ($result->outcome) {
            RefundExecutionOutcome::Refunded => $this->addFlashMessage(self::translate($labelPrefix . 'refunded', [$refundProviderLabel])),
            RefundExecutionOutcome::Pending => $this->addFlashMessage(
                self::translate($labelPrefix . 'pending', [$refundProviderLabel]),
                '',
                ContextualFeedbackSeverity::INFO
            ),
            RefundExecutionOutcome::Failed => $this->addFlashMessage(
                self::translate($labelPrefix . 'failed', [$refundProviderLabel, $result->reason]),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
            RefundExecutionOutcome::NotHandled => $this->addFlashMessage(
                self::translate($labelPrefix . 'not_handled', [$refundProviderLabel]),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
            RefundExecutionOutcome::NotPending => $this->addFlashMessage(
                self::translate($labelPrefix . 'not_pending'),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
            RefundExecutionOutcome::AlreadyExecuted => $this->addFlashMessage(
                self::translate($labelPrefix . 'already_executed', [$result->transactionId]),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
        };

        foreach ($result->refundStatusChange?->refundStatusChange->errors ?? [] as $error) {
            $this->addFlashMessage($error, '', ContextualFeedbackSeverity::ERROR);
        }
    }

    private function reportRefundCreation(RefundCreationResult $result, Item $orderItem): void
    {
        $labelPrefix = self::LABEL_PREFIX . 'create_refund_action.';
        $productTitles = implode(', ', self::findProductTitles($orderItem, $result->exceededOrderProductUids));

        match ($result->outcome) {
            RefundCreationOutcome::Created => $this->addFlashMessage(self::translate($labelPrefix . 'success')),
            RefundCreationOutcome::CountExceeded => $this->addFlashMessage(
                self::translate($labelPrefix . 'count_exceeded', [$productTitles]),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
            RefundCreationOutcome::AmountExceeded => $this->addFlashMessage(
                self::translate($labelPrefix . 'amount_exceeded', [$productTitles]),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
            RefundCreationOutcome::PaidAmountExceeded => $this->addFlashMessage(
                self::translate($labelPrefix . 'paid_amount_exceeded'),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
            RefundCreationOutcome::NotPaid => $this->addFlashMessage(
                self::translate($labelPrefix . 'not_paid'),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
            RefundCreationOutcome::Vetoed => $this->addFlashMessage(
                self::translate($labelPrefix . 'vetoed', [$result->vetoReason]),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
        };

        // e.g. a credit note which could not be sent, the refund is created anyway
        foreach ($result->errors as $error) {
            $this->addFlashMessage($error, '', ContextualFeedbackSeverity::ERROR);
        }
    }

    /**
     * @param array<string, string> $refundProviders
     *
     * @return array<string, string>
     */
    private static function createRefundProviderOptions(array $refundProviders): array
    {
        if ($refundProviders === []) {
            return [];
        }

        return ['' => self::translate('tx_cart.backend.order.refunds.refund_provider.none')] + $refundProviders;
    }

    /**
     * @param array<array-key, mixed> $countsByOrderProductUid
     *
     * @return array<int, int>
     */
    private static function filterCounts(array $countsByOrderProductUid): array
    {
        $counts = [];
        foreach ($countsByOrderProductUid as $orderProductUid => $count) {
            if (is_numeric($orderProductUid) && is_numeric($count) && (int) $count > 0) {
                $counts[(int) $orderProductUid] = (int) $count;
            }
        }

        return $counts;
    }
}
