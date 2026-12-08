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
use Extcode\Cart\Domain\Order\Fulfillment\OrderItemLock;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantities;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;
use Extcode\Cart\Domain\Order\Fulfillment\OrderShippingStatusUpdater;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Order\AfterReversalCreationEvent;
use Extcode\Cart\Event\Order\BeforeReversalCreationEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * @internal
 */
final readonly class ReversalCreationService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private OrderProductQuantityCalculator $orderProductQuantityCalculator,
        private ReversalRepository $reversalRepository,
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
        Reversal $reversal,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): ReversalCreationResult {
        $this->assertCanBeCreated($reversal);
        $source = $this->statusTransition->resolveSource($request, $source);
        $now = $this->statusTransition->getNow();
        $backendUserUid = $this->statusTransition->getBackendUserUid();

        $orderProductQuantities = $this->orderProductQuantityCalculator->calculateForOrderItem($reversal->orderItemUid);
        self::assertProductsBelongToTheOrder($reversal, $orderProductQuantities);

        $beforeReversalCreationEvent = new BeforeReversalCreationEvent(
            $reversal->withOverrideReason(''),
            $orderProductQuantities,
            $source,
            $initiator,
            $backendUserUid
        );
        $this->eventDispatcher->dispatch($beforeReversalCreationEvent);
        $vetoReason = $beforeReversalCreationEvent->getVetoReason();
        if ($beforeReversalCreationEvent->isVetoed()) {
            if ($source !== OrderChangeSource::Backend || trim($reversal->overrideReason) === '') {
                return new ReversalCreationResult(ReversalCreationOutcome::Vetoed, vetoReason: $vetoReason);
            }
        } else {
            $reversal = $reversal->withOverrideReason('');
        }
        $reversal = $reversal->withStatusChangedAt($reversal->status, $now);

        $result = $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            fn (): ReversalCreationResult => $this->store($reversal, $now, $source, $backendUserUid, $initiator, $vetoReason)
        );
        if (!$result->isCreated() || $result->reversal === null || $result->orderChange === null) {
            return $result;
        }

        // after the transaction, listeners may take time, e.g. to send an email
        $afterReversalCreationEvent = new AfterReversalCreationEvent($result->reversal, $result->orderChange);
        $this->eventDispatcher->dispatch($afterReversalCreationEvent);

        return new ReversalCreationResult(
            $result->outcome,
            $result->reversal,
            $result->orderChange,
            vetoReason: $vetoReason,
            errors: [
                ...$afterReversalCreationEvent->getErrors(),
                ...$this->orderProductRestocker->restockIfAccepted($result->reversal),
            ],
            shippingStatusChange: $reversal->type === ReversalType::Cancellation
                ? $this->orderShippingStatusUpdater->changeToDerivedStatus($reversal->orderItemUid, $initiator, $request, $source)
                : null,
        );
    }

    private function store(
        Reversal $reversal,
        DateTimeImmutable $now,
        OrderChangeSource $source,
        int $backendUserUid,
        string $initiator,
        string $vetoReason
    ): ReversalCreationResult {
        $this->orderItemLock->lock($reversal->orderItemUid);

        $exceededOrderProductUids = $this->findExceededOrderProductUids($reversal);
        if ($exceededOrderProductUids !== []) {
            return new ReversalCreationResult(
                ReversalCreationOutcome::QuantityExceeded,
                exceededOrderProductUids: $exceededOrderProductUids
            );
        }

        $storedReversal = $this->reversalRepository->findByUid($this->reversalRepository->add($reversal))
            ?? throw new RuntimeException('The stored cancellation or return could not be found.', 1796400005);

        $data = [
            'products' => array_map(
                static fn (ReversalProduct $reversalProduct): array => [
                    'orderProduct' => $reversalProduct->orderProductUid,
                    'count' => $reversalProduct->count,
                ],
                $storedReversal->products
            ),
        ];
        if ($storedReversal->overrideReason !== '') {
            $data['vetoReason'] = $vetoReason;
            $data['overrideReason'] = $storedReversal->overrideReason;
        }
        $orderChange = new OrderChange(
            orderItem: $storedReversal->orderItemUid,
            type: $storedReversal->type->getOrderChangeType(),
            oldValue: '',
            newValue: $storedReversal->status,
            date: $now,
            source: $source,
            backendUser: $backendUserUid,
            initiator: $initiator,
            subject: $storedReversal->getOrderChangeSubject(),
            data: $data,
        );

        return new ReversalCreationResult(
            ReversalCreationOutcome::Created,
            $storedReversal,
            $orderChange->withUid($this->orderChangeRepository->add($orderChange))
        );
    }

    private function assertCanBeCreated(Reversal $reversal): void
    {
        if ($reversal->uid !== 0) {
            throw new InvalidArgumentException('The cancellation or return ' . $reversal->uid . ' is stored already.', 1796400001);
        }
        if (
            $reversal->isRejected()
            || !$this->orderStatusRegistry->hasStatus($reversal->type->getStatusType(), $reversal->status)
        ) {
            throw new InvalidArgumentException(
                'A ' . $reversal->type->value . ' can not be created with the status "' . $reversal->status . '".',
                1796400002
            );
        }
        if ($reversal->products === []) {
            throw new InvalidArgumentException('A ' . $reversal->type->value . ' needs at least one product.', 1796400003);
        }
        foreach ($reversal->products as $reversalProduct) {
            if ($reversalProduct->count <= 0) {
                throw new InvalidArgumentException(
                    'The count of the ordered product ' . $reversalProduct->orderProductUid . ' must be greater than 0.',
                    1796400004
                );
            }
        }
    }

    private static function assertProductsBelongToTheOrder(Reversal $reversal, OrderProductQuantities $orderProductQuantities): void
    {
        foreach ($reversal->products as $reversalProduct) {
            if ($orderProductQuantities->findByOrderProductUid($reversalProduct->orderProductUid) === null) {
                throw new InvalidArgumentException(
                    'The ordered product ' . $reversalProduct->orderProductUid . ' does not belong to the order item ' . $reversal->orderItemUid . '.',
                    1796400006
                );
            }
        }
    }

    /**
     * @return list<int>
     */
    private function findExceededOrderProductUids(Reversal $reversal): array
    {
        $orderProductQuantities = $this->orderProductQuantityCalculator->calculateForOrderItem($reversal->orderItemUid);

        $exceededOrderProductUids = [];
        foreach (self::sumCountsByOrderProductUid($reversal) as $orderProductUid => $count) {
            $orderProductQuantity = $orderProductQuantities->findByOrderProductUid($orderProductUid);
            $availableCount = match ($reversal->type) {
                ReversalType::Cancellation => $orderProductQuantity?->getCountAvailableForCancellation(),
                ReversalType::Return => $orderProductQuantity?->getCountAvailableForReturn(),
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
    private static function sumCountsByOrderProductUid(Reversal $reversal): array
    {
        $countsByOrderProductUid = [];
        foreach ($reversal->products as $reversalProduct) {
            $countsByOrderProductUid[$reversalProduct->orderProductUid]
                = ($countsByOrderProductUid[$reversalProduct->orderProductUid] ?? 0) + $reversalProduct->count;
        }

        return $countsByOrderProductUid;
    }
}
