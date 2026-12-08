<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\OrderItemLock;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\ExecuteRefundEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Executes a pending refund at the payment provider via the payment extension
 * which added the refund provider in the CollectRefundProvidersEvent.
 *
 * @internal
 */
final readonly class RefundExecutionService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private RefundRepository $refundRepository,
        private RefundStatusChangeService $refundStatusChangeService,
        private OrderChangeRepository $orderChangeRepository,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function execute(
        Refund $refund,
        Item $orderItem,
        string $refundProvider,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): RefundExecutionResult {
        if ($refund->uid === 0 || $refund->orderItemUid !== $orderItem->getUid()) {
            throw new InvalidArgumentException(
                'Only stored refunds of the order item ' . $orderItem->getUid() . ' can be executed.',
                1796900001
            );
        }

        // The lock of the order is held while the provider is asked: a second
        // request waits and finds the transaction id, so the money is not paid
        // back twice; a webhook of the provider waits as well and confirms the
        // refund instead of storing it again.
        $providerResult = $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            fn (): ProviderRefundResult|RefundExecutionResult => $this->requestRefund($refund->uid, $orderItem, $refundProvider)
        );
        if ($providerResult instanceof RefundExecutionResult) {
            return $providerResult;
        }

        $refund = $this->refundRepository->findByUid($refund->uid) ?? $refund;
        $source = $this->statusTransition->resolveSource($request, $source);
        $orderChange = new OrderChange(
            orderItem: $refund->orderItemUid,
            type: OrderChangeType::REFUND_EXECUTION,
            oldValue: '',
            newValue: $providerResult->outcome->value,
            date: $this->statusTransition->getNow(),
            source: $source,
            backendUser: $this->statusTransition->getBackendUserUid(),
            initiator: $initiator,
            subject: $refund->getOrderChangeSubject(),
            data: array_filter([
                'refundProvider' => $refundProvider,
                'transactionId' => $providerResult->transactionId,
                'reason' => $providerResult->reason,
                'gross' => $refund->getGross(),
            ], static fn (float|string $value): bool => $value !== ''),
        );

        return new RefundExecutionResult(
            $providerResult->outcome,
            $providerResult->transactionId,
            $providerResult->reason,
            $orderChange->withUid($this->orderChangeRepository->add($orderChange)),
            $providerResult->outcome === RefundExecutionOutcome::Refunded
                ? $this->refundStatusChangeService->change($refund, RefundStatus::REFUNDED, RefundStatus::PENDING, $initiator, $request, $source)
                : null,
        );
    }

    private function requestRefund(int $refundUid, Item $orderItem, string $refundProvider): ProviderRefundResult|RefundExecutionResult
    {
        $this->orderItemLock->lock((int) $orderItem->getUid());

        $refund = $this->refundRepository->findByUid($refundUid);
        if ($refund === null || $refund->status !== RefundStatus::PENDING) {
            return new RefundExecutionResult(RefundExecutionOutcome::NotPending);
        }
        if ($refund->transactionId !== '') {
            return new RefundExecutionResult(RefundExecutionOutcome::AlreadyExecuted, $refund->transactionId);
        }

        $executeRefundEvent = new ExecuteRefundEvent($orderItem, $refund, $refundProvider);
        $this->eventDispatcher->dispatch($executeRefundEvent);
        $providerResult = $executeRefundEvent->getResult();
        if ($providerResult === null) {
            return new RefundExecutionResult(RefundExecutionOutcome::NotHandled);
        }

        if ($providerResult->transactionId !== '') {
            $this->refundRepository->setTransactionIdIfEmpty($refundUid, $providerResult->transactionId);
        }

        return $providerResult;
    }
}
