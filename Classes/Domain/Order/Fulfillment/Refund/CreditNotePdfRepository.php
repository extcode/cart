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
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileRepository;

/**
 * Attaches the PDFs of credit notes to their refund. A refund is no Extbase
 * model, so a document extension like cart_pdf can not add a file reference
 * to it like to the order item.
 *
 * @internal
 */
final readonly class CreditNotePdfRepository
{
    private const REFUND_TABLE_NAME = 'tx_cart_domain_model_order_refund';

    private const FIELD_NAME = 'credit_note_pdfs';

    private const FILE_REFERENCE_TABLE_NAME = 'sys_file_reference';

    public function __construct(
        private ConnectionPool $connectionPool,
        private FileRepository $fileRepository,
        private Context $context,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function add(Refund $refund, FileInterface $file): void
    {
        $refundRow = $this->connectionPool->getConnectionForTable(self::REFUND_TABLE_NAME)
            ->select(['pid', self::FIELD_NAME], self::REFUND_TABLE_NAME, ['uid' => $refund->uid, 'deleted' => 0])
            ->fetchAssociative()
        ;
        if ($refundRow === false) {
            throw new InvalidArgumentException('The refund ' . $refund->uid . ' does not exist.', 1796700001);
        }

        $count = self::toInt($refundRow[self::FIELD_NAME] ?? 0);
        $timestamp = $this->getCurrentTimestamp();

        $this->connectionPool->getConnectionForTable(self::REFUND_TABLE_NAME)->transactional(
            static function (Connection $connection) use ($refund, $file, $refundRow, $count, $timestamp): void {
                $connection->insert(
                    self::FILE_REFERENCE_TABLE_NAME,
                    [
                        'pid' => self::toInt($refundRow['pid'] ?? 0),
                        'tstamp' => $timestamp,
                        'crdate' => $timestamp,
                        'uid_local' => $file->getProperty('uid'),
                        'uid_foreign' => $refund->uid,
                        'tablenames' => self::REFUND_TABLE_NAME,
                        'fieldname' => self::FIELD_NAME,
                        'sorting_foreign' => $count + 1,
                    ]
                );
                $queryBuilder = $connection->createQueryBuilder();
                $queryBuilder
                    ->update(self::REFUND_TABLE_NAME)
                    ->set(self::FIELD_NAME, $queryBuilder->quoteIdentifier(self::FIELD_NAME) . ' + 1', false)
                    ->set('tstamp', $timestamp)
                    ->where(
                        $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($refund->uid, Connection::PARAM_INT))
                    )
                    ->executeStatement()
                ;
            }
        );
    }

    /**
     * @return list<FileReference> the latest last
     */
    public function findByRefund(Refund $refund): array
    {
        return array_values($this->fileRepository->findByRelation(self::REFUND_TABLE_NAME, self::FIELD_NAME, $refund->uid));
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
}
