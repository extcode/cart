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
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\ServiceType;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterRefundStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeRefundStatusChangeEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
final readonly class RefundStatusChangeService
{
    public function __construct(
        private RefundRepository $refundRepository,
        private OrderStatusRegistry $orderStatusRegistry,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
        private OrderPaymentStatusUpdater $orderPaymentStatusUpdater,
    ) {
    }

    public function change(
        Refund $refund,
        string $toStatus,
        string $fromStatus,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): RefundStatusChangeResult {
        $source = $this->statusTransition->resolveSource($request, $source);

        if ($refund->uid === 0) {
            throw new InvalidArgumentException('The status can only be changed for stored refunds.', 1796600010);
        }

        if (!$this->orderStatusRegistry->hasStatus(ServiceType::Refund, $toStatus)) {
            return new RefundStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::UnknownStatus));
        }

        if ($toStatus === $fromStatus) {
            return new RefundStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::Unchanged));
        }

        if (RefundStatus::isFinal($fromStatus)) {
            return new RefundStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::NotAllowed));
        }

        $backendUserUid = $this->statusTransition->getBackendUserUid();
        $beforeRefundStatusChangeEvent = new BeforeRefundStatusChangeEvent(
            $refund,
            $fromStatus,
            $toStatus,
            $source,
            $initiator,
            $backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeRefundStatusChangeEvent);
        if ($beforeRefundStatusChangeEvent->isVetoed()) {
            return new RefundStatusChangeResult(
                new StatusChangeResult(StatusChangeOutcome::Vetoed, vetoReason: $beforeRefundStatusChangeEvent->getVetoReason())
            );
        }

        $result = $this->statusTransition->apply(
            new OrderChange(
                orderItem: $refund->orderItemUid,
                type: OrderChangeType::REFUND_STATUS,
                oldValue: $fromStatus,
                newValue: $toStatus,
                date: $this->statusTransition->getNow(),
                source: $source,
                backendUser: $backendUserUid,
                initiator: $initiator,
                subject: $refund->getOrderChangeSubject(),
            ),
            fn (string $fromStatus, string $toStatus, DateTimeImmutable $date): bool => $this->refundRepository->changeStatusIfExpected($refund->uid, $fromStatus, $toStatus, $date),
            fn (): ?string => $this->refundRepository->findStatusByRefundUid($refund->uid),
        );

        if ($result->orderChange === null) {
            return new RefundStatusChangeResult($result);
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $afterRefundStatusChangeEvent = new AfterRefundStatusChangeEvent($refund->withStatus($toStatus), $result->orderChange);
        $this->eventDispatcher->dispatch($afterRefundStatusChangeEvent);
        if ($afterRefundStatusChangeEvent->getErrors() !== []) {
            $result = new StatusChangeResult($result->outcome, $result->orderChange, errors: $afterRefundStatusChangeEvent->getErrors());
        }

        return new RefundStatusChangeResult(
            $result,
            $toStatus === RefundStatus::REFUNDED
                ? $this->orderPaymentStatusUpdater->changeToDerivedStatus($refund->orderItemUid, $initiator, $request, $source)
                : null
        );
    }
}
