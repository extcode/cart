<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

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
 */
final readonly class OrderReturnProductChangeService
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderItemLock $orderItemLock,
        private OrderReturnRepository $orderReturnRepository,
        private OrderChangeRepository $orderChangeRepository,
        private StatusTransition $statusTransition,
    ) {
    }

    /**
     * @param list<OrderReturnProduct> $orderReturnProducts identified by their uid, only the restock flag and the condition are changed
     *
     * @throws InvalidArgumentException
     */
    public function change(
        OrderReturn $orderReturn,
        array $orderReturnProducts,
        string $fromStatus,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): StatusChangeResult {
        if ($orderReturn->uid === 0) {
            throw new InvalidArgumentException('The products can only be changed for stored cancellations and returns.', 1796400021);
        }
        if (ReturnStatus::isFinal($fromStatus)) {
            return new StatusChangeResult(StatusChangeOutcome::NotAllowed);
        }

        $source = $this->statusTransition->resolveSource($request, $source);
        $now = $this->statusTransition->getNow();
        $backendUserUid = $this->statusTransition->getBackendUserUid();

        return $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            function () use ($orderReturn, $orderReturnProducts, $fromStatus, $initiator, $source, $now, $backendUserUid): StatusChangeResult {
                $this->orderItemLock->lock($orderReturn->orderItemUid);
                $storedStatus = $this->orderReturnRepository->findStatusForUpdate($orderReturn->uid);
                if ($storedStatus !== $fromStatus) {
                    return new StatusChangeResult(StatusChangeOutcome::Stale, storedStatus: $storedStatus);
                }

                $storedOrderReturn = $this->orderReturnRepository->findByUid($orderReturn->uid) ?? $orderReturn;
                $changedOrderReturnProducts = self::findChangedOrderReturnProducts($storedOrderReturn, $orderReturnProducts);
                if ($changedOrderReturnProducts === []) {
                    return new StatusChangeResult(StatusChangeOutcome::Unchanged);
                }

                $this->orderReturnRepository->changeProducts($orderReturn->uid, $changedOrderReturnProducts, $now);

                $orderChange = new OrderChange(
                    orderItem: $orderReturn->orderItemUid,
                    type: OrderChangeType::ORDER_RETURN_PRODUCTS,
                    oldValue: '',
                    newValue: '',
                    date: $now,
                    source: $source,
                    backendUser: $backendUserUid,
                    initiator: $initiator,
                    subject: $orderReturn->getOrderChangeSubject(),
                    data: [
                        'products' => array_map(
                            static fn (OrderReturnProduct $orderReturnProduct): array => [
                                'orderProduct' => $orderReturnProduct->orderProductUid,
                                'count' => $orderReturnProduct->count,
                                'condition' => $orderReturnProduct->condition->value ?? '',
                                'restock' => $orderReturnProduct->isRestocked,
                            ],
                            $changedOrderReturnProducts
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
     * @param list<OrderReturnProduct> $orderReturnProducts
     *
     * @return list<OrderReturnProduct> the stored products with the changed restock flag and condition
     */
    private static function findChangedOrderReturnProducts(OrderReturn $storedOrderReturn, array $orderReturnProducts): array
    {
        $storedOrderReturnProductsByUid = [];
        foreach ($storedOrderReturn->products as $storedOrderReturnProduct) {
            $storedOrderReturnProductsByUid[$storedOrderReturnProduct->uid] = $storedOrderReturnProduct;
        }

        $changedOrderReturnProducts = [];
        foreach ($orderReturnProducts as $orderReturnProduct) {
            $storedOrderReturnProduct = $storedOrderReturnProductsByUid[$orderReturnProduct->uid]
                ?? throw new InvalidArgumentException(
                    'The product ' . $orderReturnProduct->uid . ' does not belong to the ' . $storedOrderReturn->type->value . ' ' . $storedOrderReturn->uid . '.',
                    1796400022
                );
            if ($storedOrderReturn->type === OrderReturnType::Cancellation && $orderReturnProduct->condition !== null) {
                throw new InvalidArgumentException('The products of a cancellation have no condition.', 1796400023);
            }
            if (
                $orderReturnProduct->isRestocked === $storedOrderReturnProduct->isRestocked
                && $orderReturnProduct->condition === $storedOrderReturnProduct->condition
            ) {
                continue;
            }

            $changedOrderReturnProducts[] = new OrderReturnProduct(
                orderProductUid: $storedOrderReturnProduct->orderProductUid,
                count: $storedOrderReturnProduct->count,
                isRestocked: $orderReturnProduct->isRestocked,
                condition: $orderReturnProduct->condition,
                uid: $storedOrderReturnProduct->uid,
            );
        }

        return $changedOrderReturnProducts;
    }
}
