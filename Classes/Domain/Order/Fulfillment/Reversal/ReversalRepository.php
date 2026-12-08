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
use Doctrine\DBAL\Platforms\SQLitePlatform;
use InvalidArgumentException;
use LogicException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * @internal
 */
final readonly class ReversalRepository
{
    private const REVERSAL_TABLE_NAME = 'tx_cart_domain_model_order_reversal';

    private const REVERSAL_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_reversal_product';

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {
    }

    /**
     * @return int the uid of the stored cancellation or return
     */
    public function add(Reversal $reversal): int
    {
        $orderItemPid = $this->findPidOfOrderItem($reversal->orderItemUid);
        $timestamp = $this->getCurrentTimestamp();

        return $this->connectionPool->getConnectionForTable(self::REVERSAL_TABLE_NAME)->transactional(
            static function (Connection $connection) use ($reversal, $orderItemPid, $timestamp): int {
                $connection->insert(
                    self::REVERSAL_TABLE_NAME,
                    [
                        'pid' => $orderItemPid,
                        'tstamp' => $timestamp,
                        'crdate' => $timestamp,
                        'item' => $reversal->orderItemUid,
                        'type' => $reversal->type->value,
                        'status' => $reversal->status,
                        'reason' => $reversal->reason,
                        'return_number' => $reversal->returnNumber,
                        'received_date' => $reversal->receivedDate?->getTimestamp() ?? 0,
                        'override_reason' => $reversal->overrideReason,
                        'note' => $reversal->note,
                        'products' => count($reversal->products),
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
                $reversalUid = (int) $connection->lastInsertId();

                foreach ($reversal->products as $reversalProduct) {
                    $connection->insert(
                        self::REVERSAL_PRODUCT_TABLE_NAME,
                        [
                            'pid' => $orderItemPid,
                            'tstamp' => $timestamp,
                            'crdate' => $timestamp,
                            'reversal' => $reversalUid,
                            'order_product' => $reversalProduct->orderProductUid,
                            'count' => $reversalProduct->count,
                            'restock' => (int) $reversalProduct->isRestocked,
                            'item_condition' => $reversalProduct->condition->value ?? '',
                        ],
                        [
                            'pid' => Connection::PARAM_INT,
                            'tstamp' => Connection::PARAM_INT,
                            'crdate' => Connection::PARAM_INT,
                            'reversal' => Connection::PARAM_INT,
                            'order_product' => Connection::PARAM_INT,
                            'count' => Connection::PARAM_INT,
                            'restock' => Connection::PARAM_INT,
                        ]
                    );
                }

                $queryBuilder = $connection->createQueryBuilder();
                $queryBuilder
                    ->update(self::ORDER_ITEM_TABLE_NAME)
                    ->set('reversals', $queryBuilder->quoteIdentifier('reversals') . ' + 1', false)
                    ->where(
                        $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($reversal->orderItemUid, Connection::PARAM_INT))
                    )
                    ->executeStatement()
                ;

                return $reversalUid;
            }
        );
    }

    public function changeStatusIfExpected(int $reversalUid, string $fromStatus, string $toStatus, DateTimeImmutable $date): bool
    {
        $affectedRows = $this->connectionPool->getConnectionForTable(self::REVERSAL_TABLE_NAME)->update(
            self::REVERSAL_TABLE_NAME,
            [
                'status' => $toStatus,
                'tstamp' => $date->getTimestamp(),
            ],
            [
                'uid' => $reversalUid,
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

    public function setReceivedDateIfEmpty(int $reversalUid, DateTimeImmutable $receivedDate): void
    {
        $this->connectionPool->getConnectionForTable(self::REVERSAL_TABLE_NAME)->update(
            self::REVERSAL_TABLE_NAME,
            [
                'received_date' => $receivedDate->getTimestamp(),
            ],
            [
                'uid' => $reversalUid,
                'received_date' => 0,
            ],
            [
                'received_date' => Connection::PARAM_INT,
                'uid' => Connection::PARAM_INT,
            ]
        );
    }

    public function findStatusByReversalUid(int $reversalUid): ?string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REVERSAL_TABLE_NAME);
        $status = $queryBuilder
            ->select('status')
            ->from(self::REVERSAL_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($reversalUid, Connection::PARAM_INT))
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
    public function findStatusForUpdate(int $reversalUid): ?string
    {
        $connection = $this->connectionPool->getConnectionForTable(self::REVERSAL_TABLE_NAME);
        if (!$connection->isTransactionActive()) {
            throw new LogicException('The cancellation or return can only be locked within a transaction.', 1796400020);
        }

        $queryBuilder = $connection->createQueryBuilder();
        $queryBuilder
            ->select('status')
            ->from(self::REVERSAL_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($reversalUid, Connection::PARAM_INT))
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
     * @param list<ReversalProduct> $reversalProducts
     */
    public function changeProducts(int $reversalUid, array $reversalProducts, DateTimeImmutable $date): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::REVERSAL_PRODUCT_TABLE_NAME);
        foreach ($reversalProducts as $reversalProduct) {
            $connection->update(
                self::REVERSAL_PRODUCT_TABLE_NAME,
                [
                    'restock' => (int) $reversalProduct->isRestocked,
                    'item_condition' => $reversalProduct->condition->value ?? '',
                    'tstamp' => $date->getTimestamp(),
                ],
                [
                    'uid' => $reversalProduct->uid,
                    'reversal' => $reversalUid,
                ],
                [
                    'restock' => Connection::PARAM_INT,
                    'tstamp' => Connection::PARAM_INT,
                    'uid' => Connection::PARAM_INT,
                    'reversal' => Connection::PARAM_INT,
                ]
            );
        }
    }

    public function findByUid(int $reversalUid): ?Reversal
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REVERSAL_TABLE_NAME);
        $reversalRow = $queryBuilder
            ->select('*')
            ->from(self::REVERSAL_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($reversalUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative()
        ;

        if ($reversalRow === false) {
            return null;
        }

        $reversalProducts = $this->findReversalProductsByReversalUids([$reversalUid]);

        return self::mapRowToReversal($reversalRow, $reversalProducts[$reversalUid] ?? []);
    }

    /**
     * @return list<Reversal> cancellations and returns, oldest first
     */
    public function findByOrderItem(int $orderItemUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REVERSAL_TABLE_NAME);
        $reversalRows = $queryBuilder
            ->select('*')
            ->from(self::REVERSAL_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('item', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT))
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $reversalUids = array_map(static fn (array $reversalRow): int => self::toInt($reversalRow['uid'] ?? 0), $reversalRows);
        $reversalProducts = $this->findReversalProductsByReversalUids($reversalUids);

        return array_map(
            static fn (array $reversalRow): Reversal => self::mapRowToReversal(
                $reversalRow,
                $reversalProducts[self::toInt($reversalRow['uid'] ?? 0)] ?? []
            ),
            $reversalRows
        );
    }

    /**
     * @param list<int> $reversalUids
     *
     * @return array<int, list<ReversalProduct>> by uid of the cancellation or return
     */
    private function findReversalProductsByReversalUids(array $reversalUids): array
    {
        if ($reversalUids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REVERSAL_PRODUCT_TABLE_NAME);
        $reversalProductRows = $queryBuilder
            ->select('*')
            ->from(self::REVERSAL_PRODUCT_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in(
                    'reversal',
                    $queryBuilder->createNamedParameter($reversalUids, Connection::PARAM_INT_ARRAY)
                )
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $reversalProductsByReversalUid = [];
        foreach ($reversalProductRows as $reversalProductRow) {
            $reversalUid = self::toInt($reversalProductRow['reversal'] ?? 0);
            $reversalProductsByReversalUid[$reversalUid][] = new ReversalProduct(
                orderProductUid: self::toInt($reversalProductRow['order_product'] ?? 0),
                count: self::toInt($reversalProductRow['count'] ?? 0),
                isRestocked: (bool) self::toInt($reversalProductRow['restock'] ?? 0),
                condition: ItemCondition::tryFrom(self::toString($reversalProductRow['item_condition'] ?? '')),
                uid: self::toInt($reversalProductRow['uid'] ?? 0),
            );
        }

        return $reversalProductsByReversalUid;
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
     * @param array<string, mixed> $reversalRow
     * @param list<ReversalProduct> $reversalProducts
     */
    private static function mapRowToReversal(array $reversalRow, array $reversalProducts): Reversal
    {
        $receivedTimestamp = self::toInt($reversalRow['received_date'] ?? 0);

        return new Reversal(
            orderItemUid: self::toInt($reversalRow['item'] ?? 0),
            type: ReversalType::from(self::toString($reversalRow['type'] ?? '')),
            status: self::toString($reversalRow['status'] ?? ''),
            products: $reversalProducts,
            reason: self::toString($reversalRow['reason'] ?? ''),
            returnNumber: self::toString($reversalRow['return_number'] ?? ''),
            receivedDate: $receivedTimestamp > 0 ? new DateTimeImmutable('@' . $receivedTimestamp) : null,
            overrideReason: self::toString($reversalRow['override_reason'] ?? ''),
            note: self::toString($reversalRow['note'] ?? ''),
            uid: self::toInt($reversalRow['uid'] ?? 0),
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
