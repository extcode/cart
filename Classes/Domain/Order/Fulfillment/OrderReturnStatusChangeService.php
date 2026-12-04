<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterOrderReturnStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeOrderReturnStatusChangeEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class OrderReturnStatusChangeService
{
    /**
     * Listeners of the after event restock or refund on these status, which
     * can not be undone by a status change.
     */
    private const FINAL_STATUSES = [
        ReturnStatus::ACCEPTED,
        ReturnStatus::REJECTED,
    ];

    public function __construct(
        private OrderReturnRepository $orderReturnRepository,
        private OrderStatusRegistry $orderStatusRegistry,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
        private OrderShippingStatusUpdater $orderShippingStatusUpdater,
        private OrderProductRestocker $orderProductRestocker,
    ) {
    }

    public function change(
        OrderReturn $orderReturn,
        string $toStatus,
        string $fromStatus,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): OrderReturnStatusChangeResult {
        $source = $this->statusTransition->resolveSource($request, $source);

        if ($orderReturn->uid === 0) {
            throw new InvalidArgumentException('The status can only be changed for stored cancellations and returns.', 1796400010);
        }

        if (!$this->orderStatusRegistry->hasStatus($orderReturn->type->getStatusType(), $toStatus)) {
            return new OrderReturnStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::UnknownStatus));
        }

        if ($toStatus === $fromStatus) {
            return new OrderReturnStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::Unchanged));
        }

        if (in_array($fromStatus, self::FINAL_STATUSES, true)) {
            return new OrderReturnStatusChangeResult(new StatusChangeResult(StatusChangeOutcome::NotAllowed));
        }

        $backendUserUid = $this->statusTransition->getBackendUserUid();
        $beforeOrderReturnStatusChangeEvent = new BeforeOrderReturnStatusChangeEvent(
            $orderReturn,
            $fromStatus,
            $toStatus,
            $source,
            $initiator,
            $backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeOrderReturnStatusChangeEvent);
        if ($beforeOrderReturnStatusChangeEvent->isVetoed()) {
            return new OrderReturnStatusChangeResult(
                new StatusChangeResult(StatusChangeOutcome::Vetoed, vetoReason: $beforeOrderReturnStatusChangeEvent->getVetoReason())
            );
        }

        $result = $this->statusTransition->apply(
            new OrderChange(
                orderItem: $orderReturn->orderItemUid,
                type: $orderReturn->type->getOrderChangeType(),
                oldValue: $fromStatus,
                newValue: $toStatus,
                date: $this->statusTransition->getNow(),
                source: $source,
                backendUser: $backendUserUid,
                initiator: $initiator,
                subject: $orderReturn->getOrderChangeSubject(),
            ),
            fn (string $fromStatus, string $toStatus, DateTimeImmutable $date): bool => $this->changeStoredStatusIfExpected($orderReturn, $fromStatus, $toStatus, $date),
            fn (): ?string => $this->orderReturnRepository->findStatusByOrderReturnUid($orderReturn->uid),
        );

        if ($result->orderChange === null) {
            return new OrderReturnStatusChangeResult($result);
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $orderReturnWithNewStatus = $orderReturn->withStatusChangedAt($toStatus, $result->orderChange->date);
        $afterOrderReturnStatusChangeEvent = new AfterOrderReturnStatusChangeEvent($orderReturnWithNewStatus, $result->orderChange);
        $this->eventDispatcher->dispatch($afterOrderReturnStatusChangeEvent);
        $errors = [
            ...$afterOrderReturnStatusChangeEvent->getErrors(),
            ...$this->orderProductRestocker->restockIfAccepted($orderReturnWithNewStatus),
        ];
        if ($errors !== []) {
            $result = new StatusChangeResult($result->outcome, $result->orderChange, errors: $errors);
        }

        return new OrderReturnStatusChangeResult(
            $result,
            $orderReturn->type === OrderReturnType::Cancellation
                ? $this->orderShippingStatusUpdater->changeToDerivedStatus($orderReturn->orderItemUid, $initiator, $request, $source)
                : null
        );
    }

    private function changeStoredStatusIfExpected(OrderReturn $orderReturn, string $fromStatus, string $toStatus, DateTimeImmutable $date): bool
    {
        if (!$this->orderReturnRepository->changeStatusIfExpected($orderReturn->uid, $fromStatus, $toStatus, $date)) {
            return false;
        }

        $orderReturnWithNewStatus = $orderReturn->withStatusChangedAt($toStatus, $date);
        if ($orderReturnWithNewStatus->receivedDate !== null) {
            $this->orderReturnRepository->setReceivedDateIfEmpty($orderReturn->uid, $orderReturnWithNewStatus->receivedDate);
        }

        return true;
    }
}
