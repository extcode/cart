<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Status;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Model\Order\AbstractService;
use Extcode\Cart\Domain\Model\Order\Payment;
use Extcode\Cart\Domain\Model\Order\Shipping;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeContext;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Event\Order\AfterStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeStatusChangeEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Changes the payment or the shipping status of an order and writes the
 * change to the order history (tx_cart_domain_model_order_change).
 *
 * The status is only changed if the order still has the expected status
 * ($fromStatus). The update is atomic, so of several requests with the same
 * expected status only one changes the status.
 *
 * Listeners of the BeforeStatusChangeEvent can veto a change, the
 * AfterStatusChangeEvent is dispatched after a change.
 */
final readonly class StatusChangeService
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderStatusRegistry $orderStatusRegistry,
        private StatusTransition $statusTransition,
        private OrderChangeContextFactory $orderChangeContextFactory,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * On success the new status is set to the given service as well. It is
     * not persisted again by Extbase as long as the service is not passed to
     * a repository; the clean state still contains the old status.
     *
     * Without a given source it is determined from the request (backend,
     * frontend or CLI), by default the one in $GLOBALS['TYPO3_REQUEST']. A
     * server-to-server request, e.g. the notification of a payment provider,
     * passes OrderChangeSource::Api.
     *
     * @param string $initiator who or what triggered the change if not a backend user, e.g. "cart_paypal" or "erp_sync"
     */
    public function change(
        AbstractService $service,
        string $toStatus,
        string $fromStatus,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): StatusChangeResult {
        $context = $source === null
            ? $this->orderChangeContextFactory->fromRequest($request, $initiator)
            : $this->orderChangeContextFactory->withSource($source, $initiator);

        return $this->changeInContext($service, $toStatus, $fromStatus, $context);
    }

    /**
     * @internal
     */
    public function changeInContext(
        AbstractService $service,
        string $toStatus,
        string $fromStatus,
        OrderChangeContext $context
    ): StatusChangeResult {
        [$serviceType, $changeType] = self::getServiceTypeAndChangeType($service);
        $serviceUid = $service->getUid();
        $orderItem = $service->getItem();
        $orderItemUid = $orderItem?->getUid();
        if ($serviceUid === null || $orderItem === null || $orderItemUid === null) {
            throw new InvalidArgumentException('The status can only be changed for persisted orders.', 1795089001);
        }

        if (!$this->orderStatusRegistry->hasStatus($serviceType, $toStatus)) {
            return new StatusChangeResult(StatusChangeOutcome::UnknownStatus);
        }

        if ($toStatus === $fromStatus) {
            return new StatusChangeResult(StatusChangeOutcome::Unchanged);
        }

        $beforeStatusChangeEvent = new BeforeStatusChangeEvent(
            $orderItem,
            $service,
            $serviceType,
            $fromStatus,
            $toStatus,
            $context->source,
            $context->initiator,
            $context->backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeStatusChangeEvent);
        if ($beforeStatusChangeEvent->isVetoed()) {
            return new StatusChangeResult(StatusChangeOutcome::Vetoed, vetoReason: $beforeStatusChangeEvent->getVetoReason());
        }

        $table = 'tx_cart_domain_model_order_' . $serviceType->value;
        $result = $this->statusTransition->apply(
            new OrderChange(
                orderItem: $orderItemUid,
                type: $changeType,
                oldValue: $fromStatus,
                newValue: $toStatus,
                date: $context->date,
                source: $context->source,
                backendUser: $context->backendUserUid,
                initiator: $context->initiator,
            ),
            fn (string $fromStatus, string $toStatus, DateTimeImmutable $date): bool => $this->changeStoredStatusIfExpected($table, $serviceUid, $fromStatus, $toStatus, $date),
            fn (): ?string => $this->findStoredStatus($table, $serviceUid),
        );

        if ($result->orderChange !== null) {
            $service->setStatus($toStatus);

            // after the transaction, listeners may take time, e.g. to send an email
            $afterStatusChangeEvent = new AfterStatusChangeEvent($orderItem, $service, $serviceType, $result->orderChange);
            $this->eventDispatcher->dispatch($afterStatusChangeEvent);
            if ($afterStatusChangeEvent->getErrors() !== []) {
                return new StatusChangeResult($result->outcome, $result->orderChange, errors: $afterStatusChangeEvent->getErrors());
            }
        }

        return $result;
    }

    /**
     * @return array{ServiceType, string}
     */
    private static function getServiceTypeAndChangeType(AbstractService $service): array
    {
        return match (true) {
            $service instanceof Payment => [ServiceType::Payment, OrderChangeType::PAYMENT_STATUS],
            $service instanceof Shipping => [ServiceType::Shipping, OrderChangeType::SHIPPING_STATUS],
            default => throw new InvalidArgumentException(
                'The status can only be changed for a payment or a shipping, ' . $service::class . ' given.',
                1795089002
            ),
        };
    }

    private function changeStoredStatusIfExpected(
        string $table,
        int $serviceUid,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $date
    ): bool {
        $affectedRows = $this->connectionPool->getConnectionForTable($table)->update(
            $table,
            [
                'status' => $toStatus,
                'tstamp' => $date->getTimestamp(),
            ],
            [
                'uid' => $serviceUid,
                'status' => $fromStatus,
            ],
            [
                'tstamp' => Connection::PARAM_INT,
                'uid' => Connection::PARAM_INT,
            ]
        );

        return $affectedRows > 0;
    }

    private function findStoredStatus(string $table, int $serviceUid): ?string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $status = $queryBuilder
            ->select('status')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($serviceUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne()
        ;

        return is_string($status) ? $status : null;
    }
}
