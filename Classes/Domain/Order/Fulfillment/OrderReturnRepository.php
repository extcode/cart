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
use Doctrine\DBAL\Platforms\SQLitePlatform;
use InvalidArgumentException;
use LogicException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class OrderReturnRepository
{
    private const ORDER_RETURN_TABLE_NAME = 'tx_cart_domain_model_order_return';

    private const ORDER_RETURN_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_return_product';

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {
    }

    /**
     * @return int the uid of the stored cancellation or return
     */
    public function add(OrderReturn $orderReturn): int
    {
        $orderItemPid = $this->findPidOfOrderItem($orderReturn->orderItemUid);
        $timestamp = $this->getCurrentTimestamp();

        return $this->connectionPool->getConnectionForTable(self::ORDER_RETURN_TABLE_NAME)->transactional(
            static function (Connection $connection) use ($orderReturn, $orderItemPid, $timestamp): int {
                $connection->insert(
                    self::ORDER_RETURN_TABLE_NAME,
                    [
                        'pid' => $orderItemPid,
                        'tstamp' => $timestamp,
                        'crdate' => $timestamp,
                        'item' => $orderReturn->orderItemUid,
                        'type' => $orderReturn->type->value,
                        'status' => $orderReturn->status,
                        'reason' => $orderReturn->reason,
                        'return_number' => $orderReturn->returnNumber,
                        'received_date' => $orderReturn->receivedDate?->getTimestamp() ?? 0,
                        'override_reason' => $orderReturn->overrideReason,
                        'note' => $orderReturn->note,
                        'products' => count($orderReturn->products),
                    ],
                    [
                        'pid' => Connection::PARAM_INT,
                        'tstamp' => Connection::PARAM_INT,
                        'crdate' => Connection::PARAM_INT,
                        'item' => Connection::PARAM_INT,
                        'received_date' => Connection::PARAM_INT,
                        'products' => Connection::PARAM_INT,
                    ]
                );
                $orderReturnUid = (int) $connection->lastInsertId();

                foreach ($orderReturn->products as $orderReturnProduct) {
                    $connection->insert(
                        self::ORDER_RETURN_PRODUCT_TABLE_NAME,
                        [
                            'pid' => $orderItemPid,
                            'tstamp' => $timestamp,
                            'crdate' => $timestamp,
                            'order_return' => $orderReturnUid,
                            'order_product' => $orderReturnProduct->orderProductUid,
                            'count' => $orderReturnProduct->count,
                            'restock' => (int) $orderReturnProduct->isRestocked,
                            'item_condition' => $orderReturnProduct->condition->value ?? '',
                        ],
                        [
                            'pid' => Connection::PARAM_INT,
                            'tstamp' => Connection::PARAM_INT,
                            'crdate' => Connection::PARAM_INT,
                            'order_return' => Connection::PARAM_INT,
                            'order_product' => Connection::PARAM_INT,
                            'count' => Connection::PARAM_INT,
                            'restock' => Connection::PARAM_INT,
                        ]
                    );
                }

                $queryBuilder = $connection->createQueryBuilder();
                $queryBuilder
                    ->update(self::ORDER_ITEM_TABLE_NAME)
                    ->set('returns', $queryBuilder->quoteIdentifier('returns') . ' + 1', false)
                    ->where(
                        $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($orderReturn->orderItemUid, Connection::PARAM_INT))
                    )
                    ->executeStatement()
                ;

                return $orderReturnUid;
            }
        );
    }

    public function changeStatusIfExpected(int $orderReturnUid, string $fromStatus, string $toStatus, DateTimeImmutable $date): bool
    {
        $affectedRows = $this->connectionPool->getConnectionForTable(self::ORDER_RETURN_TABLE_NAME)->update(
            self::ORDER_RETURN_TABLE_NAME,
            [
                'status' => $toStatus,
                'tstamp' => $date->getTimestamp(),
            ],
            [
                'uid' => $orderReturnUid,
                'status' => $fromStatus,
                'deleted' => 0,
            ],
            [
                'tstamp' => Connection::PARAM_INT,
                'uid' => Connection::PARAM_INT,
                'deleted' => Connection::PARAM_INT,
            ]
        );

        return $affectedRows > 0;
    }

    public function setReceivedDateIfEmpty(int $orderReturnUid, DateTimeImmutable $receivedDate): void
    {
        $this->connectionPool->getConnectionForTable(self::ORDER_RETURN_TABLE_NAME)->update(
            self::ORDER_RETURN_TABLE_NAME,
            [
                'received_date' => $receivedDate->getTimestamp(),
            ],
            [
                'uid' => $orderReturnUid,
                'received_date' => 0,
            ],
            [
                'received_date' => Connection::PARAM_INT,
                'uid' => Connection::PARAM_INT,
            ]
        );
    }

    public function findStatusByOrderReturnUid(int $orderReturnUid): ?string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_RETURN_TABLE_NAME);
        $status = $queryBuilder
            ->select('status')
            ->from(self::ORDER_RETURN_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($orderReturnUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne()
        ;

        return is_string($status) ? $status : null;
    }

    /**
     * Locks the cancellation or return until the end of the transaction, a
     * status change has to wait until the changes of its products are stored.
     *
     * @throws LogicException
     */
    public function findStatusForUpdate(int $orderReturnUid): ?string
    {
        $connection = $this->connectionPool->getConnectionForTable(self::ORDER_RETURN_TABLE_NAME);
        if (!$connection->isTransactionActive()) {
            throw new LogicException('The cancellation or return can only be locked within a transaction.', 1796400020);
        }

        $queryBuilder = $connection->createQueryBuilder();
        $queryBuilder
            ->select('status')
            ->from(self::ORDER_RETURN_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($orderReturnUid, Connection::PARAM_INT))
            )
        ;
        // SQLite does not support SELECT ... FOR UPDATE, the first write of the transaction locks the database
        if (!$connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $queryBuilder->getConcreteQueryBuilder()->forUpdate();
        }
        $status = $queryBuilder->executeQuery()->fetchOne();

        return is_string($status) ? $status : null;
    }

    /**
     * Changes the restock flag and the condition of the given products, the
     * counts are kept.
     *
     * @param list<OrderReturnProduct> $orderReturnProducts
     */
    public function changeProducts(int $orderReturnUid, array $orderReturnProducts, DateTimeImmutable $date): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::ORDER_RETURN_PRODUCT_TABLE_NAME);
        foreach ($orderReturnProducts as $orderReturnProduct) {
            $connection->update(
                self::ORDER_RETURN_PRODUCT_TABLE_NAME,
                [
                    'restock' => (int) $orderReturnProduct->isRestocked,
                    'item_condition' => $orderReturnProduct->condition->value ?? '',
                    'tstamp' => $date->getTimestamp(),
                ],
                [
                    'uid' => $orderReturnProduct->uid,
                    'order_return' => $orderReturnUid,
                ],
                [
                    'restock' => Connection::PARAM_INT,
                    'tstamp' => Connection::PARAM_INT,
                    'uid' => Connection::PARAM_INT,
                    'order_return' => Connection::PARAM_INT,
                ]
            );
        }
    }

    public function findByUid(int $orderReturnUid): ?OrderReturn
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_RETURN_TABLE_NAME);
        $orderReturnRow = $queryBuilder
            ->select('*')
            ->from(self::ORDER_RETURN_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($orderReturnUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative()
        ;

        if ($orderReturnRow === false) {
            return null;
        }

        $orderReturnProducts = $this->findOrderReturnProductsByOrderReturnUids([$orderReturnUid]);

        return self::mapRowToOrderReturn($orderReturnRow, $orderReturnProducts[$orderReturnUid] ?? []);
    }

    /**
     * @return list<OrderReturn> cancellations and returns, oldest first
     */
    public function findByOrderItem(int $orderItemUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_RETURN_TABLE_NAME);
        $orderReturnRows = $queryBuilder
            ->select('*')
            ->from(self::ORDER_RETURN_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('item', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT))
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $orderReturnUids = array_map(static fn (array $orderReturnRow): int => self::toInt($orderReturnRow['uid'] ?? 0), $orderReturnRows);
        $orderReturnProducts = $this->findOrderReturnProductsByOrderReturnUids($orderReturnUids);

        return array_map(
            static fn (array $orderReturnRow): OrderReturn => self::mapRowToOrderReturn(
                $orderReturnRow,
                $orderReturnProducts[self::toInt($orderReturnRow['uid'] ?? 0)] ?? []
            ),
            $orderReturnRows
        );
    }

    /**
     * @param list<int> $orderReturnUids
     *
     * @return array<int, list<OrderReturnProduct>> by uid of the cancellation or return
     */
    private function findOrderReturnProductsByOrderReturnUids(array $orderReturnUids): array
    {
        if ($orderReturnUids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_RETURN_PRODUCT_TABLE_NAME);
        $orderReturnProductRows = $queryBuilder
            ->select('*')
            ->from(self::ORDER_RETURN_PRODUCT_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in(
                    'order_return',
                    $queryBuilder->createNamedParameter($orderReturnUids, Connection::PARAM_INT_ARRAY)
                )
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $orderReturnProductsByOrderReturnUid = [];
        foreach ($orderReturnProductRows as $orderReturnProductRow) {
            $orderReturnUid = self::toInt($orderReturnProductRow['order_return'] ?? 0);
            $orderReturnProductsByOrderReturnUid[$orderReturnUid][] = new OrderReturnProduct(
                orderProductUid: self::toInt($orderReturnProductRow['order_product'] ?? 0),
                count: self::toInt($orderReturnProductRow['count'] ?? 0),
                isRestocked: (bool) self::toInt($orderReturnProductRow['restock'] ?? 0),
                condition: ItemCondition::tryFrom(self::toString($orderReturnProductRow['item_condition'] ?? '')),
                uid: self::toInt($orderReturnProductRow['uid'] ?? 0),
            );
        }

        return $orderReturnProductsByOrderReturnUid;
    }

    private function findPidOfOrderItem(int $orderItemUid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_ITEM_TABLE_NAME);
        $orderItemPid = $queryBuilder
            ->select('pid')
            ->from(self::ORDER_ITEM_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne()
        ;

        if ($orderItemPid === false) {
            throw new InvalidArgumentException('The order item ' . $orderItemUid . ' does not exist.', 1796386149);
        }

        return self::toInt($orderItemPid);
    }

    /**
     * @param array<string, mixed> $orderReturnRow
     * @param list<OrderReturnProduct> $orderReturnProducts
     */
    private static function mapRowToOrderReturn(array $orderReturnRow, array $orderReturnProducts): OrderReturn
    {
        $receivedTimestamp = self::toInt($orderReturnRow['received_date'] ?? 0);

        return new OrderReturn(
            orderItemUid: self::toInt($orderReturnRow['item'] ?? 0),
            type: OrderReturnType::from(self::toString($orderReturnRow['type'] ?? '')),
            status: self::toString($orderReturnRow['status'] ?? ''),
            products: $orderReturnProducts,
            reason: self::toString($orderReturnRow['reason'] ?? ''),
            returnNumber: self::toString($orderReturnRow['return_number'] ?? ''),
            receivedDate: $receivedTimestamp > 0 ? new DateTimeImmutable('@' . $receivedTimestamp) : null,
            overrideReason: self::toString($orderReturnRow['override_reason'] ?? ''),
            note: self::toString($orderReturnRow['note'] ?? ''),
            uid: self::toInt($orderReturnRow['uid'] ?? 0),
        );
    }

    private function getCurrentTimestamp(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return ($now instanceof DateTimeImmutable ? $now : new DateTimeImmutable())->getTimestamp();
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
