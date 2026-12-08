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
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\OrderItemLock;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterRefundCreationEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Stores a refund made at the payment provider, e.g. reported by a webhook:
 * a refund made in the dashboard of the provider is created, a pending refund
 * executed from the backend is confirmed. The transaction id makes it
 * idempotent, a notification sent twice stores nothing.
 *
 * The paid amount is not checked: the money is paid back already.
 *
 * @internal
 */
final readonly class ReportedRefundService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    /**
     * Amounts below a cent are rounding differences.
     */
    private const TOLERANCE = 0.005;

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private RefundableOrderLoader $refundableOrderLoader,
        private RefundRepository $refundRepository,
        private RefundStatusChangeService $refundStatusChangeService,
        private OrderChangeRepository $orderChangeRepository,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
        private OrderPaymentStatusUpdater $orderPaymentStatusUpdater,
        private Features $features,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function report(
        int $orderItemUid,
        float $gross,
        string $transactionId,
        string $title = '',
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): ReportedRefundResult {
        if (trim($transactionId) === '') {
            throw new InvalidArgumentException('A reported refund needs the transaction id of the provider.', 1796900002);
        }
        if ($gross <= 0.0) {
            throw new InvalidArgumentException('The gross of a reported refund must be positive.', 1796900003);
        }
        if (!$this->features->isFeatureEnabled(FeatureToggle::NAME)) {
            return new ReportedRefundResult(ReportedRefundOutcome::Disabled);
        }

        $source = $this->statusTransition->resolveSource($request, $source);
        $now = $this->statusTransition->getNow();
        $backendUserUid = $this->statusTransition->getBackendUserUid();

        $result = $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            fn (): ReportedRefundResult => $this->store($orderItemUid, $gross, trim($transactionId), $title, $now, $source, $backendUserUid, $initiator)
        );

        if ($result->outcome === ReportedRefundOutcome::Confirmed && $result->refund !== null) {
            return $this->confirm($result->refund, $initiator, $request, $source);
        }
        if ($result->outcome !== ReportedRefundOutcome::Created || $result->refund === null || $result->orderChange === null) {
            return $result;
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $afterRefundCreationEvent = new AfterRefundCreationEvent($result->refund, $result->orderChange);
        $this->eventDispatcher->dispatch($afterRefundCreationEvent);

        return new ReportedRefundResult(
            $result->outcome,
            $result->refund,
            $result->orderChange,
            paymentStatusChange: $this->orderPaymentStatusUpdater->changeToDerivedStatus($orderItemUid, $initiator, $request, $source),
            errors: $afterRefundCreationEvent->getErrors(),
        );
    }

    private function store(
        int $orderItemUid,
        float $gross,
        string $transactionId,
        string $title,
        DateTimeImmutable $now,
        OrderChangeSource $source,
        int $backendUserUid,
        string $initiator
    ): ReportedRefundResult {
        $this->orderItemLock->lock($orderItemUid);

        $storedRefund = $this->refundRepository->findByOrderItemAndTransactionId($orderItemUid, $transactionId);
        if ($storedRefund !== null) {
            return new ReportedRefundResult(
                $storedRefund->status === RefundStatus::PENDING ? ReportedRefundOutcome::Confirmed : ReportedRefundOutcome::AlreadyStored,
                $storedRefund
            );
        }

        $refundableOrder = $this->refundableOrderLoader->load($orderItemUid);
        $refund = new Refund(
            orderItemUid: $orderItemUid,
            status: RefundStatus::REFUNDED,
            lines: self::createLines($refundableOrder, round($gross, 2), $title),
            transactionId: $transactionId,
        );
        $storedRefund = $this->refundRepository->findByUid($this->refundRepository->add($refund))
            ?? throw new RuntimeException('The stored refund could not be found.', 1796900004);

        $data = [
            'gross' => $storedRefund->getGross(),
            'reported' => true,
        ];
        if ($refundableOrder->getRefundedGross() + $storedRefund->getGross() > $refundableOrder->getPaidAmount() + self::TOLERANCE) {
            $data['paidAmountExceeded'] = true;
        }
        $orderChange = new OrderChange(
            orderItem: $orderItemUid,
            type: OrderChangeType::REFUND_STATUS,
            oldValue: '',
            newValue: $storedRefund->status,
            date: $now,
            source: $source,
            backendUser: $backendUserUid,
            initiator: $initiator,
            subject: $storedRefund->getOrderChangeSubject(),
            data: $data,
        );

        return new ReportedRefundResult(
            ReportedRefundOutcome::Created,
            $storedRefund,
            $orderChange->withUid($this->orderChangeRepository->add($orderChange)),
        );
    }

    private function confirm(Refund $refund, string $initiator, ?ServerRequestInterface $request, OrderChangeSource $source): ReportedRefundResult
    {
        $refundStatusChange = $this->refundStatusChangeService->change(
            $refund,
            RefundStatus::REFUNDED,
            RefundStatus::PENDING,
            $initiator,
            $request,
            $source
        );

        return new ReportedRefundResult(
            $refundStatusChange->isChanged() ? ReportedRefundOutcome::Confirmed : ReportedRefundOutcome::NotConfirmed,
            $refundStatusChange->isChanged() ? $refund->withStatus(RefundStatus::REFUNDED) : $refund,
            refundStatusChange: $refundStatusChange,
            paymentStatusChange: $refundStatusChange->paymentStatusChange,
            errors: $refundStatusChange->refundStatusChange->errors,
        );
    }

    /**
     * The provider reports only the gross. It is split into one free line per
     * tax class of the order, weighted by the gross of the products, shipping
     * and payment in the tax class; the last line gets the remainder.
     *
     * @return list<RefundLine>
     */
    private static function createLines(RefundableOrder $refundableOrder, float $gross, string $title): array
    {
        $weights = [];
        foreach ([...$refundableOrder->products, $refundableOrder->shipping, $refundableOrder->payment] as $orderLine) {
            if ($orderLine !== null && $orderLine->gross > 0.0 && isset($refundableOrder->taxClasses[$orderLine->taxClassUid])) {
                $weights[$orderLine->taxClassUid] = ($weights[$orderLine->taxClassUid] ?? 0.0) + $orderLine->gross;
            }
        }
        if ($weights === []) {
            return [new RefundLine(RefundLineType::Free, $gross, $gross, 0.0, 0, $title)];
        }
        ksort($weights);

        $totalWeight = array_sum($weights);
        $remainingGross = $gross;
        $lines = [];
        $lastTaxClassUid = array_key_last($weights);
        foreach ($weights as $taxClassUid => $weight) {
            $lineGross = $taxClassUid === $lastTaxClassUid ? round($remainingGross, 2) : round($gross * $weight / $totalWeight, 2);
            $remainingGross -= $lineGross;
            $tax = round($lineGross - $lineGross / (1 + $refundableOrder->taxClasses[$taxClassUid]), 2);
            $lines[] = new RefundLine(RefundLineType::Free, $lineGross, round($lineGross - $tax, 2), $tax, $taxClassUid, $title);
        }

        return $lines;
    }
}
