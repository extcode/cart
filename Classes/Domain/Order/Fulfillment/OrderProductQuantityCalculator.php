<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class OrderProductQuantityCalculator
{
    private const ORDER_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_product';

    public function __construct(
        private ConnectionPool $connectionPool,
        private ShipmentRepository $shipmentRepository,
        private OrderReturnRepository $orderReturnRepository,
    ) {
    }

    public function calculateForOrderItem(int $orderItemUid): OrderProductQuantities
    {
        $counts = [];
        foreach ($this->shipmentRepository->findByOrderItem($orderItemUid) as $shipment) {
            if ($shipment->status === ShipmentStatus::CANCELED) {
                continue;
            }
            foreach ($shipment->products as $shipmentProduct) {
                self::addCount($counts, 'countInUncanceledShipments', $shipmentProduct->orderProductUid, $shipmentProduct->count);
                if ($shipment->isShipped()) {
                    self::addCount($counts, 'shippedCount', $shipmentProduct->orderProductUid, $shipmentProduct->count);
                }
            }
        }
        foreach ($this->orderReturnRepository->findByOrderItem($orderItemUid) as $orderReturn) {
            if ($orderReturn->isRejected()) {
                continue;
            }
            [$unrejectedCountName, $acceptedCountName] = match ($orderReturn->type) {
                OrderReturnType::Cancellation => ['countInUnrejectedCancellations', 'canceledCount'],
                OrderReturnType::Return => ['countInUnrejectedReturns', 'returnedCount'],
            };
            foreach ($orderReturn->products as $orderReturnProduct) {
                self::addCount($counts, $unrejectedCountName, $orderReturnProduct->orderProductUid, $orderReturnProduct->count);
                if ($orderReturn->isAccepted()) {
                    self::addCount($counts, $acceptedCountName, $orderReturnProduct->orderProductUid, $orderReturnProduct->count);
                }
            }
        }

        return new OrderProductQuantities(...array_map(
            static function (array $orderProductRow) use ($counts): OrderProductQuantity {
                $orderProductUid = self::toInt($orderProductRow['uid'] ?? 0);

                return new OrderProductQuantity(
                    orderProductUid: $orderProductUid,
                    isShippable: (bool) self::toInt($orderProductRow['shippable'] ?? 0),
                    orderedCount: self::toInt($orderProductRow['count'] ?? 0),
                    countInUncanceledShipments: $counts['countInUncanceledShipments'][$orderProductUid] ?? 0,
                    shippedCount: $counts['shippedCount'][$orderProductUid] ?? 0,
                    isCancelable: (bool) self::toInt($orderProductRow['cancelable'] ?? 0),
                    isReturnable: (bool) self::toInt($orderProductRow['returnable'] ?? 0),
                    countInUnrejectedCancellations: $counts['countInUnrejectedCancellations'][$orderProductUid] ?? 0,
                    canceledCount: $counts['canceledCount'][$orderProductUid] ?? 0,
                    countInUnrejectedReturns: $counts['countInUnrejectedReturns'][$orderProductUid] ?? 0,
                    returnedCount: $counts['returnedCount'][$orderProductUid] ?? 0,
                );
            },
            $this->findOrderProductRows($orderItemUid)
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findOrderProductRows(int $orderItemUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_PRODUCT_TABLE_NAME);

        return $queryBuilder
            ->select('uid', 'count', 'shippable', 'cancelable', 'returnable')
            ->from(self::ORDER_PRODUCT_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('item', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT))
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;
    }

    /**
     * @param array<string, array<int, int>> $counts
     */
    private static function addCount(array &$counts, string $countName, int $orderProductUid, int $count): void
    {
        $counts[$countName][$orderProductUid] = ($counts[$countName][$orderProductUid] ?? 0) + $count;
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
