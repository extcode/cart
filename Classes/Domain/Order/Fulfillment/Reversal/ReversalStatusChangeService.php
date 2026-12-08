<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\OrderShippingStatusUpdater;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterReversalStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeReversalStatusChangeEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
final readonly class ReversalStatusChangeService
{
    public function __construct(
        private ReversalRepository $reversalRepository,
        private OrderStatusRegistry $orderStatusRegistry,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
        private OrderShippingStatusUpdater $orderShippingStatusUpdater,
        private OrderProductRestocker $orderProductRestocker,
    ) {
    }

    public function change(
        Reversal $reversal,
        string $toStatus,
        string $fromStatus,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): ReversalStatusChangeResult {
        $source = $this->statusTransition->resolveSource($request, $source);

        if ($reversal->uid === 0) {
            throw new InvalidArgumentException('The status can only be changed for stored cancellations and returns.', 1796400010);
        }

        if (!$this->orderStatusRegistry->hasStatus($reversal->type->getStatusType(), $toStatus)) {
            return new ReversalStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::UnknownStatus));
        }

        if ($toStatus === $fromStatus) {
            return new ReversalStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::Unchanged));
        }

        if (ReturnStatus::isFinal($fromStatus)) {
            return new ReversalStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::NotAllowed));
        }

        $backendUserUid = $this->statusTransition->getBackendUserUid();
        $beforeReversalStatusChangeEvent = new BeforeReversalStatusChangeEvent(
            $reversal,
            $fromStatus,
            $toStatus,
            $source,
            $initiator,
            $backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeReversalStatusChangeEvent);
        if ($beforeReversalStatusChangeEvent->isVetoed()) {
            return new ReversalStatusChangeResult(
                new StatusChangeResult(StatusChangeOutcome::Vetoed, vetoReason: $beforeReversalStatusChangeEvent->getVetoReason())
            );
        }

        $result = $this->statusTransition->apply(
            new OrderChange(
                orderItem: $reversal->orderItemUid,
                type: $reversal->type->getOrderChangeType(),
                oldValue: $fromStatus,
                newValue: $toStatus,
                date: $this->statusTransition->getNow(),
                source: $source,
                backendUser: $backendUserUid,
                initiator: $initiator,
                subject: $reversal->getOrderChangeSubject(),
            ),
            fn (string $fromStatus, string $toStatus, DateTimeImmutable $date): bool => $this->changeStoredStatusIfExpected($reversal, $fromStatus, $toStatus, $date),
            fn (): ?string => $this->reversalRepository->findStatusByReversalUid($reversal->uid),
        );

        if ($result->orderChange === null) {
            return new ReversalStatusChangeResult($result);
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $reversalWithNewStatus = $reversal->withStatusChangedAt($toStatus, $result->orderChange->date);
        $afterReversalStatusChangeEvent = new AfterReversalStatusChangeEvent($reversalWithNewStatus, $result->orderChange);
        $this->eventDispatcher->dispatch($afterReversalStatusChangeEvent);
        $errors = [
            ...$afterReversalStatusChangeEvent->getErrors(),
            ...$this->orderProductRestocker->restockIfAccepted($reversalWithNewStatus),
        ];
        if ($errors !== []) {
            $result = new StatusChangeResult($result->outcome, $result->orderChange, errors: $errors);
        }

        return new ReversalStatusChangeResult(
            $result,
            $reversal->type === ReversalType::Cancellation
                ? $this->orderShippingStatusUpdater->changeToDerivedStatus($reversal->orderItemUid, $initiator, $request, $source)
                : null
        );
    }

    private function changeStoredStatusIfExpected(Reversal $reversal, string $fromStatus, string $toStatus, DateTimeImmutable $date): bool
    {
        if (!$this->reversalRepository->changeStatusIfExpected($reversal->uid, $fromStatus, $toStatus, $date)) {
            return false;
        }

        $reversalWithNewStatus = $reversal->withStatusChangedAt($toStatus, $date);
        if ($reversalWithNewStatus->receivedDate !== null) {
            $this->reversalRepository->setReceivedDateIfEmpty($reversal->uid, $reversalWithNewStatus->receivedDate);
        }

        return true;
    }
}
