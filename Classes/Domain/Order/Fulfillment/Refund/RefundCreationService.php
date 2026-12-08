<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\OrderItemLock;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterRefundCreationEvent;
use Extcode\Cart\Event\Order\BeforeRefundCreationEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * @internal
 */
final readonly class RefundCreationService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    /**
     * Amounts below a cent are rounding differences.
     */
    private const TOLERANCE = 0.005;

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private OrderProductQuantityCalculator $orderProductQuantityCalculator,
        private RefundableOrderLoader $refundableOrderLoader,
        private RefundRepository $refundRepository,
        private RefundSettings $refundSettings,
        private OrderChangeRepository $orderChangeRepository,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
        private OrderPaymentStatusUpdater $orderPaymentStatusUpdater,
    ) {
    }

    /**
     * The override reason of the refund is only used if a check of the counts
     * or amounts of the products fails or a listener vetoes, and the request
     * comes from the backend. The paid amount can not be exceeded.
     *
     * @throws InvalidArgumentException
     */
    public function create(
        Refund $refund,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): RefundCreationResult {
        self::assertCanBeCreated($refund);
        $source = $this->statusTransition->resolveSource($request, $source);
        $now = $this->statusTransition->getNow();
        $backendUserUid = $this->statusTransition->getBackendUserUid();
        $isOverridable = $source === OrderChangeSource::Backend && trim($refund->overrideReason) !== '';

        $refundableOrder = $this->refundableOrderLoader->load($refund->orderItemUid);
        self::assertLinesBelongToTheOrder($refund, $refundableOrder);
        if (!$refundableOrder->isPaid() && !$this->refundSettings->areUnpaidOrdersRefundable($refundableOrder->pid)) {
            return new RefundCreationResult(RefundCreationOutcome::NotPaid);
        }

        $beforeRefundCreationEvent = new BeforeRefundCreationEvent(
            $refund->withOverrideReason(''),
            $refundableOrder,
            $source,
            $initiator,
            $backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeRefundCreationEvent);
        $vetoReason = $beforeRefundCreationEvent->getVetoReason();
        if ($beforeRefundCreationEvent->isVetoed() && !$isOverridable) {
            return new RefundCreationResult(RefundCreationOutcome::Vetoed, vetoReason: $vetoReason);
        }

        $result = $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            fn (): RefundCreationResult => $this->store($refund, $isOverridable, $beforeRefundCreationEvent->isVetoed(), $vetoReason, $now, $source, $backendUserUid, $initiator)
        );
        if (!$result->isCreated() || $result->refund === null || $result->orderChange === null) {
            return $result;
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $afterRefundCreationEvent = new AfterRefundCreationEvent($result->refund, $result->orderChange);
        $this->eventDispatcher->dispatch($afterRefundCreationEvent);

        return new RefundCreationResult(
            $result->outcome,
            $result->refund,
            $result->orderChange,
            $result->exceededOrderProductUids,
            $vetoReason,
            $afterRefundCreationEvent->getErrors(),
            $result->refund->status === RefundStatus::REFUNDED
                ? $this->orderPaymentStatusUpdater->changeToDerivedStatus($refund->orderItemUid, $initiator, $request, $source)
                : null,
        );
    }

    private function store(
        Refund $refund,
        bool $isOverridable,
        bool $isVetoed,
        string $vetoReason,
        DateTimeImmutable $now,
        OrderChangeSource $source,
        int $backendUserUid,
        string $initiator
    ): RefundCreationResult {
        $this->orderItemLock->lock($refund->orderItemUid);
        $refundableOrder = $this->refundableOrderLoader->load($refund->orderItemUid);

        if ($refundableOrder->getRefundedGross() + $refund->getGross() > $refundableOrder->getPaidAmount() + self::TOLERANCE) {
            return new RefundCreationResult(RefundCreationOutcome::PaidAmountExceeded);
        }

        $countExceededOrderProductUids = $this->findOrderProductUidsWithExceededCount($refund, $refundableOrder);
        $amountExceededOrderProductUids = self::findOrderProductUidsWithExceededAmount($refund, $refundableOrder);
        if (!$isOverridable && $countExceededOrderProductUids !== []) {
            return new RefundCreationResult(RefundCreationOutcome::CountExceeded, exceededOrderProductUids: $countExceededOrderProductUids);
        }
        if (!$isOverridable && $amountExceededOrderProductUids !== []) {
            return new RefundCreationResult(RefundCreationOutcome::AmountExceeded, exceededOrderProductUids: $amountExceededOrderProductUids);
        }

        $exceededOrderProductUids = array_values(array_unique([...$countExceededOrderProductUids, ...$amountExceededOrderProductUids]));
        $isOverridden = $isVetoed || $exceededOrderProductUids !== [];
        $refund = $refund->withOverrideReason($isOverridden ? trim($refund->overrideReason) : '');

        $storedRefund = $this->refundRepository->findByUid($this->refundRepository->add($refund))
            ?? throw new RuntimeException('The stored refund could not be found.', 1796600002);

        $orderChange = new OrderChange(
            orderItem: $storedRefund->orderItemUid,
            type: OrderChangeType::REFUND_STATUS,
            oldValue: '',
            newValue: $storedRefund->status,
            date: $now,
            source: $source,
            backendUser: $backendUserUid,
            initiator: $initiator,
            subject: $storedRefund->getOrderChangeSubject(),
            data: self::createOrderChangeData($storedRefund, $isVetoed ? $vetoReason : ''),
        );

        return new RefundCreationResult(
            RefundCreationOutcome::Created,
            $storedRefund,
            $orderChange->withUid($this->orderChangeRepository->add($orderChange)),
            $exceededOrderProductUids,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function createOrderChangeData(Refund $refund, string $vetoReason): array
    {
        $data = [
            'products' => array_values(array_map(
                static fn (RefundLine $line): array => ['orderProduct' => $line->orderProductUid, 'count' => $line->count],
                array_filter($refund->lines, static fn (RefundLine $line): bool => $line->type === RefundLineType::Product)
            )),
            'gross' => $refund->getGross(),
        ];
        if ($refund->overrideReason !== '') {
            $data['vetoReason'] = $vetoReason;
            $data['overrideReason'] = $refund->overrideReason;
        }

        return $data;
    }

    /**
     * @return list<int>
     */
    private function findOrderProductUidsWithExceededCount(Refund $refund, RefundableOrder $refundableOrder): array
    {
        $orderProductQuantities = $this->orderProductQuantityCalculator->calculateForOrderItem($refund->orderItemUid);

        $exceededOrderProductUids = [];
        foreach (self::sumProductLines($refund, static fn (RefundLine $line): float => $line->count) as $orderProductUid => $count) {
            $orderProductQuantity = $orderProductQuantities->findByOrderProductUid($orderProductUid);
            $refundableCount = ($orderProductQuantity->canceledCount ?? 0) + ($orderProductQuantity->returnedCount ?? 0);
            if ($refundableOrder->getRefundedCount($orderProductUid) + $count > $refundableCount) {
                $exceededOrderProductUids[] = $orderProductUid;
            }
        }

        return $exceededOrderProductUids;
    }

    /**
     * @return list<int>
     */
    private static function findOrderProductUidsWithExceededAmount(Refund $refund, RefundableOrder $refundableOrder): array
    {
        $exceededOrderProductUids = [];
        foreach (self::sumProductLines($refund, static fn (RefundLine $line): float => $line->gross) as $orderProductUid => $gross) {
            $value = $refundableOrder->products[$orderProductUid]->gross ?? 0.0;
            if ($refundableOrder->getRefundedProductAmounts($orderProductUid)['gross'] + $gross > $value + self::TOLERANCE) {
                $exceededOrderProductUids[] = $orderProductUid;
            }
        }

        return $exceededOrderProductUids;
    }

    /**
     * @param callable(RefundLine): float $value
     *
     * @return array<int, float> by uid of the ordered product
     */
    private static function sumProductLines(Refund $refund, callable $value): array
    {
        $sums = [];
        foreach ($refund->lines as $line) {
            if ($line->type === RefundLineType::Product) {
                $sums[$line->orderProductUid] = ($sums[$line->orderProductUid] ?? 0.0) + $value($line);
            }
        }

        return $sums;
    }

    private static function assertCanBeCreated(Refund $refund): void
    {
        if ($refund->uid !== 0) {
            throw new InvalidArgumentException('The refund ' . $refund->uid . ' is stored already.', 1796600003);
        }
        if (!in_array($refund->status, [RefundStatus::PENDING, RefundStatus::REFUNDED], true)) {
            throw new InvalidArgumentException('A refund can not be created with the status "' . $refund->status . '".', 1796600004);
        }
        if ($refund->lines === []) {
            throw new InvalidArgumentException('A refund needs at least one line.', 1796600005);
        }
        foreach ($refund->lines as $line) {
            if ($line->count < 0) {
                throw new InvalidArgumentException('The count of a refund line must not be negative.', 1796600006);
            }
        }
    }

    private static function assertLinesBelongToTheOrder(Refund $refund, RefundableOrder $refundableOrder): void
    {
        $orderDiscountUids = array_map(static fn (RefundableDiscount $discount): int => $discount->uid, $refundableOrder->discounts);
        foreach ($refund->lines as $line) {
            if ($line->type === RefundLineType::Product && !isset($refundableOrder->products[$line->orderProductUid])) {
                throw new InvalidArgumentException(
                    'The ordered product ' . $line->orderProductUid . ' does not belong to the order item ' . $refund->orderItemUid . '.',
                    1796600007
                );
            }
            if ($line->type === RefundLineType::Discount && !in_array($line->orderDiscountUid, $orderDiscountUids, true)) {
                throw new InvalidArgumentException(
                    'The order discount ' . $line->orderDiscountUid . ' does not belong to the order item ' . $refund->orderItemUid . '.',
                    1796600008
                );
            }
            if ($line->taxClassUid !== 0 && !isset($refundableOrder->taxClasses[$line->taxClassUid])) {
                throw new InvalidArgumentException(
                    'The tax class ' . $line->taxClassUid . ' does not belong to the order item ' . $refund->orderItemUid . '.',
                    1796600009
                );
            }
        }
    }
}
