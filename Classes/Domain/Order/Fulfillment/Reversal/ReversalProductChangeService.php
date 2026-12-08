<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\OrderItemLock;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * The condition of returned products and whether they are restocked are often
 * only known when the return is received, they can be changed until the
 * cancellation or return is accepted or rejected.
 *
 * @internal
 */
final readonly class ReversalProductChangeService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private ReversalRepository $reversalRepository,
        private OrderChangeRepository $orderChangeRepository,
        private StatusTransition $statusTransition,
    ) {
    }

    /**
     * @param list<ReversalProduct> $reversalProducts identified by their uid, only the restock flag and the condition are changed
     *
     * @throws InvalidArgumentException
     */
    public function change(
        Reversal $reversal,
        array $reversalProducts,
        string $fromStatus,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): StatusChangeResult {
        if ($reversal->uid === 0) {
            throw new InvalidArgumentException('The products can only be changed for stored cancellations and returns.', 1796400021);
        }
        if (ReturnStatus::isFinal($fromStatus)) {
            return new StatusChangeResult(StatusChangeOutcome::NotAllowed);
        }

        $source = $this->statusTransition->resolveSource($request, $source);
        $now = $this->statusTransition->getNow();
        $backendUserUid = $this->statusTransition->getBackendUserUid();

        return $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            function () use ($reversal, $reversalProducts, $fromStatus, $initiator, $source, $now, $backendUserUid): StatusChangeResult {
                $this->orderItemLock->lock($reversal->orderItemUid);
                $storedStatus = $this->reversalRepository->findStatusForUpdate($reversal->uid);
                if ($storedStatus !== $fromStatus) {
                    return new StatusChangeResult(StatusChangeOutcome::Stale, storedStatus: $storedStatus);
                }

                $storedReversal = $this->reversalRepository->findByUid($reversal->uid) ?? $reversal;
                $changedReversalProducts = self::findChangedReversalProducts($storedReversal, $reversalProducts);
                if ($changedReversalProducts === []) {
                    return new StatusChangeResult(StatusChangeOutcome::Unchanged);
                }

                $this->reversalRepository->changeProducts($reversal->uid, $changedReversalProducts, $now);

                $orderChange = new OrderChange(
                    orderItem: $reversal->orderItemUid,
                    type: OrderChangeType::REVERSAL_PRODUCTS,
                    oldValue: '',
                    newValue: '',
                    date: $now,
                    source: $source,
                    backendUser: $backendUserUid,
                    initiator: $initiator,
                    subject: $reversal->getOrderChangeSubject(),
                    data: [
                        'products' => array_map(
                            static fn (ReversalProduct $reversalProduct): array => [
                                'orderProduct' => $reversalProduct->orderProductUid,
                                'count' => $reversalProduct->count,
                                'condition' => $reversalProduct->condition->value ?? '',
                                'restock' => $reversalProduct->isRestocked,
                            ],
                            $changedReversalProducts
                        ),
                    ],
                );

                return new StatusChangeResult(
                    StatusChangeOutcome::Changed,
                    $orderChange->withUid($this->orderChangeRepository->add($orderChange))
                );
            }
        );
    }

    /**
     * @param list<ReversalProduct> $reversalProducts
     *
     * @return list<ReversalProduct> the stored products with the changed restock flag and condition
     */
    private static function findChangedReversalProducts(Reversal $storedReversal, array $reversalProducts): array
    {
        $storedReversalProductsByUid = [];
        foreach ($storedReversal->products as $storedReversalProduct) {
            $storedReversalProductsByUid[$storedReversalProduct->uid] = $storedReversalProduct;
        }

        $changedReversalProducts = [];
        foreach ($reversalProducts as $reversalProduct) {
            $storedReversalProduct = $storedReversalProductsByUid[$reversalProduct->uid]
                ?? throw new InvalidArgumentException(
                    'The product ' . $reversalProduct->uid . ' does not belong to the ' . $storedReversal->type->value . ' ' . $storedReversal->uid . '.',
                    1796400022
                );
            if ($storedReversal->type === ReversalType::Cancellation && $reversalProduct->condition !== null) {
                throw new InvalidArgumentException('The products of a cancellation have no condition.', 1796400023);
            }
            if (
                $reversalProduct->isRestocked === $storedReversalProduct->isRestocked
                && $reversalProduct->condition === $storedReversalProduct->condition
            ) {
                continue;
            }

            $changedReversalProducts[] = new ReversalProduct(
                orderProductUid: $storedReversalProduct->orderProductUid,
                count: $storedReversalProduct->count,
                isRestocked: $reversalProduct->isRestocked,
                condition: $reversalProduct->condition,
                uid: $storedReversalProduct->uid,
            );
        }

        return $changedReversalProducts;
    }
}
