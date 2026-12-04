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
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterOrderReturnCreationEvent;
use Extcode\Cart\Event\Order\BeforeOrderReturnCreationEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class OrderReturnCreationService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private OrderProductQuantityCalculator $orderProductQuantityCalculator,
        private OrderReturnRepository $orderReturnRepository,
        private OrderChangeRepository $orderChangeRepository,
        private OrderStatusRegistry $orderStatusRegistry,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
        private OrderShippingStatusUpdater $orderShippingStatusUpdater,
        private OrderProductRestocker $orderProductRestocker,
    ) {
    }

    /**
     * The override reason of the cancellation or return is only used if a
     * listener vetoes and the request comes from the backend.
     *
     * @throws InvalidArgumentException
     */
    public function create(
        OrderReturn $orderReturn,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): OrderReturnCreationResult {
        $this->assertCanBeCreated($orderReturn);
        $source = $this->statusTransition->resolveSource($request, $source);
        $now = $this->statusTransition->getNow();
        $backendUserUid = $this->statusTransition->getBackendUserUid();

        $orderProductQuantities = $this->orderProductQuantityCalculator->calculateForOrderItem($orderReturn->orderItemUid);
        self::assertProductsBelongToTheOrder($orderReturn, $orderProductQuantities);

        $beforeOrderReturnCreationEvent = new BeforeOrderReturnCreationEvent(
            $orderReturn->withOverrideReason(''),
            $orderProductQuantities,
            $source,
            $initiator,
            $backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeOrderReturnCreationEvent);
        $vetoReason = $beforeOrderReturnCreationEvent->getVetoReason();
        if ($beforeOrderReturnCreationEvent->isVetoed()) {
            if ($source !== OrderChangeSource::Backend || trim($orderReturn->overrideReason) === '') {
                return new OrderReturnCreationResult(OrderReturnCreationOutcome::Vetoed, vetoReason: $vetoReason);
            }
        } else {
            $orderReturn = $orderReturn->withOverrideReason('');
        }
        $orderReturn = $orderReturn->withStatusChangedAt($orderReturn->status, $now);

        $result = $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            fn (): OrderReturnCreationResult => $this->store($orderReturn, $now, $source, $backendUserUid, $initiator, $vetoReason)
        );
        if (!$result->isCreated() || $result->orderReturn === null || $result->orderChange === null) {
            return $result;
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $afterOrderReturnCreationEvent = new AfterOrderReturnCreationEvent($result->orderReturn, $result->orderChange);
        $this->eventDispatcher->dispatch($afterOrderReturnCreationEvent);

        return new OrderReturnCreationResult(
            $result->outcome,
            $result->orderReturn,
            $result->orderChange,
            vetoReason: $vetoReason,
            errors: [
                ...$afterOrderReturnCreationEvent->getErrors(),
                ...$this->orderProductRestocker->restockIfAccepted($result->orderReturn),
            ],
            shippingStatusChange: $orderReturn->type === OrderReturnType::Cancellation
                ? $this->orderShippingStatusUpdater->changeToDerivedStatus($orderReturn->orderItemUid, $initiator, $request, $source)
                : null,
        );
    }

    private function store(
        OrderReturn $orderReturn,
        DateTimeImmutable $now,
        OrderChangeSource $source,
        int $backendUserUid,
        string $initiator,
        string $vetoReason
    ): OrderReturnCreationResult {
        $this->orderItemLock->lock($orderReturn->orderItemUid);

        $exceededOrderProductUids = $this->findExceededOrderProductUids($orderReturn);
        if ($exceededOrderProductUids !== []) {
            return new OrderReturnCreationResult(
                OrderReturnCreationOutcome::QuantityExceeded,
                exceededOrderProductUids: $exceededOrderProductUids
            );
        }

        $storedOrderReturn = $this->orderReturnRepository->findByUid($this->orderReturnRepository->add($orderReturn))
            ?? throw new RuntimeException('The stored cancellation or return could not be found.', 1796400005);

        $data = [
            'products' => array_map(
                static fn (OrderReturnProduct $orderReturnProduct): array => [
                    'orderProduct' => $orderReturnProduct->orderProductUid,
                    'count' => $orderReturnProduct->count,
                ],
                $storedOrderReturn->products
            ),
        ];
        if ($storedOrderReturn->overrideReason !== '') {
            $data['vetoReason'] = $vetoReason;
            $data['overrideReason'] = $storedOrderReturn->overrideReason;
        }
        $orderChange = new OrderChange(
            orderItem: $storedOrderReturn->orderItemUid,
            type: $storedOrderReturn->type->getOrderChangeType(),
            oldValue: '',
            newValue: $storedOrderReturn->status,
            date: $now,
            source: $source,
            backendUser: $backendUserUid,
            initiator: $initiator,
            subject: $storedOrderReturn->getOrderChangeSubject(),
            data: $data,
        );

        return new OrderReturnCreationResult(
            OrderReturnCreationOutcome::Created,
            $storedOrderReturn,
            $orderChange->withUid($this->orderChangeRepository->add($orderChange))
        );
    }

    private function assertCanBeCreated(OrderReturn $orderReturn): void
    {
        if ($orderReturn->uid !== 0) {
            throw new InvalidArgumentException('The cancellation or return ' . $orderReturn->uid . ' is stored already.', 1796400001);
        }
        if (
            $orderReturn->isRejected()
            || !$this->orderStatusRegistry->hasStatus($orderReturn->type->getStatusType(), $orderReturn->status)
        ) {
            throw new InvalidArgumentException(
                'A ' . $orderReturn->type->value . ' can not be created with the status "' . $orderReturn->status . '".',
                1796400002
            );
        }
        if ($orderReturn->products === []) {
            throw new InvalidArgumentException('A ' . $orderReturn->type->value . ' needs at least one product.', 1796400003);
        }
        foreach ($orderReturn->products as $orderReturnProduct) {
            if ($orderReturnProduct->count <= 0) {
                throw new InvalidArgumentException(
                    'The count of the ordered product ' . $orderReturnProduct->orderProductUid . ' must be greater than 0.',
                    1796400004
                );
            }
        }
    }

    private static function assertProductsBelongToTheOrder(OrderReturn $orderReturn, OrderProductQuantities $orderProductQuantities): void
    {
        foreach ($orderReturn->products as $orderReturnProduct) {
            if ($orderProductQuantities->findByOrderProductUid($orderReturnProduct->orderProductUid) === null) {
                throw new InvalidArgumentException(
                    'The ordered product ' . $orderReturnProduct->orderProductUid . ' does not belong to the order item ' . $orderReturn->orderItemUid . '.',
                    1796400006
                );
            }
        }
    }

    /**
     * @return list<int>
     */
    private function findExceededOrderProductUids(OrderReturn $orderReturn): array
    {
        $orderProductQuantities = $this->orderProductQuantityCalculator->calculateForOrderItem($orderReturn->orderItemUid);

        $exceededOrderProductUids = [];
        foreach (self::sumCountsByOrderProductUid($orderReturn) as $orderProductUid => $count) {
            $orderProductQuantity = $orderProductQuantities->findByOrderProductUid($orderProductUid);
            $availableCount = match ($orderReturn->type) {
                OrderReturnType::Cancellation => $orderProductQuantity?->getCountAvailableForCancellation(),
                OrderReturnType::Return => $orderProductQuantity?->getCountAvailableForReturn(),
            } ?? 0;
            if ($count > $availableCount) {
                $exceededOrderProductUids[] = $orderProductUid;
            }
        }

        return $exceededOrderProductUids;
    }

    /**
     * @return array<int, int>
     */
    private static function sumCountsByOrderProductUid(OrderReturn $orderReturn): array
    {
        $countsByOrderProductUid = [];
        foreach ($orderReturn->products as $orderReturnProduct) {
            $countsByOrderProductUid[$orderReturnProduct->orderProductUid]
                = ($countsByOrderProductUid[$orderReturnProduct->orderProductUid] ?? 0) + $orderReturnProduct->count;
        }

        return $countsByOrderProductUid;
    }
}
