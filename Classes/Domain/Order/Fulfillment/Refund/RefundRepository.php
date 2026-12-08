<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use InvalidArgumentException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * @internal
 */
final readonly class RefundRepository
{
    private const REFUND_TABLE_NAME = 'tx_cart_domain_model_order_refund';

    private const REFUND_LINE_TABLE_NAME = 'tx_cart_domain_model_order_refund_line';

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {
    }

    /**
     * The gross and net of the refund are the sums of its lines.
     *
     * @return int the uid of the stored refund
     */
    public function add(Refund $refund): int
    {
        $orderItemPid = $this->findPidOfOrderItem($refund->orderItemUid);
        $timestamp = $this->getCurrentTimestamp();

        return $this->connectionPool->getConnectionForTable(self::REFUND_TABLE_NAME)->transactional(
            static function (Connection $connection) use ($refund, $orderItemPid, $timestamp): int {
                $connection->insert(
                    self::REFUND_TABLE_NAME,
                    [
                        'pid' => $orderItemPid,
                        'tstamp' => $timestamp,
                        'crdate' => $timestamp,
                        'item' => $refund->orderItemUid,
                        'reversal' => $refund->reversalUid,
                        'status' => $refund->status,
                        'gross' => $refund->getGross(),
                        'net' => $refund->getNet(),
                        'transaction_id' => $refund->transactionId,
                        'credit_note_number' => $refund->creditNoteNumber,
                        'credit_note_date' => $refund->creditNoteDate?->getTimestamp() ?? 0,
                        'note' => $refund->note,
                        'override_reason' => $refund->overrideReason,
                        'refund_lines' => count($refund->lines),
                    ],
                    [
                        'pid' => Connection::PARAM_INT,
                        'tstamp' => Connection::PARAM_INT,
                        'crdate' => Connection::PARAM_INT,
                        'item' => Connection::PARAM_INT,
                        'reversal' => Connection::PARAM_INT,
                        'credit_note_date' => Connection::PARAM_INT,
                        'refund_lines' => Connection::PARAM_INT,
                    ]
                );
                $refundUid = (int) $connection->lastInsertId();

                foreach ($refund->lines as $line) {
                    $connection->insert(
                        self::REFUND_LINE_TABLE_NAME,
                        [
                            'pid' => $orderItemPid,
                            'tstamp' => $timestamp,
                            'crdate' => $timestamp,
                            'refund' => $refundUid,
                            'type' => $line->type->value,
                            'order_product' => $line->orderProductUid,
                            'order_discount' => $line->orderDiscountUid,
                            'count' => $line->count,
                            'title' => $line->title,
                            'gross' => $line->gross,
                            'net' => $line->net,
                            'tax' => $line->tax,
                            'tax_class' => $line->taxClassUid,
                        ],
                        [
                            'pid' => Connection::PARAM_INT,
                            'tstamp' => Connection::PARAM_INT,
                            'crdate' => Connection::PARAM_INT,
                            'refund' => Connection::PARAM_INT,
                            'order_product' => Connection::PARAM_INT,
                            'order_discount' => Connection::PARAM_INT,
                            'count' => Connection::PARAM_INT,
                            'tax_class' => Connection::PARAM_INT,
                        ]
                    );
                }

                $queryBuilder = $connection->createQueryBuilder();
                $queryBuilder
                    ->update(self::ORDER_ITEM_TABLE_NAME)
                    ->set('refunds', $queryBuilder->quoteIdentifier('refunds') . ' + 1', false)
                    ->where(
                        $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($refund->orderItemUid, Connection::PARAM_INT))
                    )
                    ->executeStatement()
                ;

                return $refundUid;
            }
        );
    }

    public function changeStatusIfExpected(int $refundUid, string $fromStatus, string $toStatus, DateTimeImmutable $date): bool
    {
        $affectedRows = $this->connectionPool->getConnectionForTable(self::REFUND_TABLE_NAME)->update(
            self::REFUND_TABLE_NAME,
            [
                'status' => $toStatus,
                'tstamp' => $date->getTimestamp(),
            ],
            [
                'uid' => $refundUid,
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

    public function setCreditNoteIfNumberIsEmpty(int $refundUid, string $creditNoteNumber, DateTimeImmutable $creditNoteDate): bool
    {
        return $this->updateIfEmpty(
            $refundUid,
            'credit_note_number',
            '',
            [
                'credit_note_number' => $creditNoteNumber,
                'credit_note_date' => $creditNoteDate->getTimestamp(),
            ]
        );
    }

    public function setCreditNoteDateIfEmpty(int $refundUid, DateTimeImmutable $creditNoteDate): bool
    {
        return $this->updateIfEmpty(
            $refundUid,
            'credit_note_date',
            0,
            [
                'credit_note_date' => $creditNoteDate->getTimestamp(),
            ]
        );
    }

    public function setTransactionIdIfEmpty(int $refundUid, string $transactionId): bool
    {
        return $this->updateIfEmpty($refundUid, 'transaction_id', '', ['transaction_id' => $transactionId]);
    }

    public function findByOrderItemAndTransactionId(int $orderItemUid, string $transactionId): ?Refund
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REFUND_TABLE_NAME);
        $refundUid = $queryBuilder
            ->select('uid')
            ->from(self::REFUND_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('item', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('transaction_id', $queryBuilder->createNamedParameter($transactionId))
            )
            ->orderBy('uid', 'ASC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne()
        ;

        return $refundUid === false ? null : $this->findByUid(self::toInt($refundUid));
    }

    public function findStatusByRefundUid(int $refundUid): ?string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REFUND_TABLE_NAME);
        $status = $queryBuilder
            ->select('status')
            ->from(self::REFUND_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($refundUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne()
        ;

        return is_string($status) ? $status : null;
    }

    public function findByUid(int $refundUid): ?Refund
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REFUND_TABLE_NAME);
        $refundRow = $queryBuilder
            ->select('*')
            ->from(self::REFUND_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($refundUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative()
        ;

        if ($refundRow === false) {
            return null;
        }

        $refundLines = $this->findRefundLinesByRefundUids([$refundUid]);

        return self::mapRowToRefund($refundRow, $refundLines[$refundUid] ?? []);
    }

    /**
     * @return list<Refund> oldest first
     */
    public function findByOrderItem(int $orderItemUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REFUND_TABLE_NAME);
        $refundRows = $queryBuilder
            ->select('*')
            ->from(self::REFUND_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('item', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT))
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $refundUids = array_map(static fn (array $refundRow): int => self::toInt($refundRow['uid'] ?? 0), $refundRows);
        $refundLines = $this->findRefundLinesByRefundUids($refundUids);

        return array_map(
            static fn (array $refundRow): Refund => self::mapRowToRefund(
                $refundRow,
                $refundLines[self::toInt($refundRow['uid'] ?? 0)] ?? []
            ),
            $refundRows
        );
    }

    /**
     * @param list<int> $refundUids
     *
     * @return array<int, list<RefundLine>> by uid of the refund
     */
    private function findRefundLinesByRefundUids(array $refundUids): array
    {
        if ($refundUids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REFUND_LINE_TABLE_NAME);
        $refundLineRows = $queryBuilder
            ->select('*')
            ->from(self::REFUND_LINE_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in(
                    'refund',
                    $queryBuilder->createNamedParameter($refundUids, Connection::PARAM_INT_ARRAY)
                )
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $refundLinesByRefundUid = [];
        foreach ($refundLineRows as $refundLineRow) {
            $refundUid = self::toInt($refundLineRow['refund'] ?? 0);
            $refundLinesByRefundUid[$refundUid][] = new RefundLine(
                type: RefundLineType::from(self::toString($refundLineRow['type'] ?? '')),
                gross: self::toFloat($refundLineRow['gross'] ?? 0),
                net: self::toFloat($refundLineRow['net'] ?? 0),
                tax: self::toFloat($refundLineRow['tax'] ?? 0),
                taxClassUid: self::toInt($refundLineRow['tax_class'] ?? 0),
                title: self::toString($refundLineRow['title'] ?? ''),
                count: self::toInt($refundLineRow['count'] ?? 0),
                orderProductUid: self::toInt($refundLineRow['order_product'] ?? 0),
                orderDiscountUid: self::toInt($refundLineRow['order_discount'] ?? 0),
                uid: self::toInt($refundLineRow['uid'] ?? 0),
            );
        }

        return $refundLinesByRefundUid;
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
            throw new InvalidArgumentException('The order item ' . $orderItemUid . ' does not exist.', 1796500001);
        }

        return self::toInt($orderItemPid);
    }

    /**
     * @param array<string, mixed> $refundRow
     * @param list<RefundLine> $refundLines
     */
    private static function mapRowToRefund(array $refundRow, array $refundLines): Refund
    {
        $creditNoteTimestamp = self::toInt($refundRow['credit_note_date'] ?? 0);

        return new Refund(
            orderItemUid: self::toInt($refundRow['item'] ?? 0),
            status: self::toString($refundRow['status'] ?? ''),
            lines: $refundLines,
            reversalUid: self::toInt($refundRow['reversal'] ?? 0),
            transactionId: self::toString($refundRow['transaction_id'] ?? ''),
            creditNoteNumber: self::toString($refundRow['credit_note_number'] ?? ''),
            creditNoteDate: $creditNoteTimestamp > 0 ? new DateTimeImmutable('@' . $creditNoteTimestamp) : null,
            note: self::toString($refundRow['note'] ?? ''),
            overrideReason: self::toString($refundRow['override_reason'] ?? ''),
            uid: self::toInt($refundRow['uid'] ?? 0),
        );
    }

    /**
     * @param array<string, int|string> $values
     */
    private function updateIfEmpty(int $refundUid, string $field, int|string $emptyValue, array $values): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::REFUND_TABLE_NAME);
        $queryBuilder
            ->update(self::REFUND_TABLE_NAME)
            ->set('tstamp', $this->getCurrentTimestamp())
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($refundUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq(
                    $field,
                    $queryBuilder->createNamedParameter($emptyValue, is_int($emptyValue) ? Connection::PARAM_INT : Connection::PARAM_STR)
                ),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            )
        ;
        foreach ($values as $valueField => $value) {
            $queryBuilder->set($valueField, $value);
        }

        return $queryBuilder->executeStatement() > 0;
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

    private static function toFloat(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
