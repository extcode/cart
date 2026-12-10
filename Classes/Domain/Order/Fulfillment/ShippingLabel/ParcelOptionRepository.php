<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DefaultRestrictionContainer;

/**
 * @internal
 */
final readonly class ParcelOptionRepository
{
    public const TABLE_NAME = 'tx_cart_domain_model_parceloption';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @return list<ParcelOption>
     */
    public function findByOrderStoragePid(int $orderStoragePid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder->setRestrictions(new DefaultRestrictionContainer());
        $rows = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($orderStoragePid, Connection::PARAM_INT))
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        return array_map(self::mapRowToParcelOption(...), $rows);
    }

    public function findByUid(int $uid): ?ParcelOption
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder->setRestrictions(new DefaultRestrictionContainer());
        $row = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative()
        ;

        return $row === false ? null : self::mapRowToParcelOption($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function mapRowToParcelOption(array $row): ParcelOption
    {
        $services = array_values(array_filter(
            array_map(trim(...), explode(',', self::toString($row['services'] ?? ''))),
            static fn (string $service): bool => $service !== ''
        ));

        return new ParcelOption(
            uid: self::toInt($row['uid'] ?? 0),
            title: self::toString($row['title'] ?? ''),
            carrier: self::toString($row['carrier'] ?? ''),
            product: self::toString($row['product'] ?? ''),
            services: $services,
            weightInGram: self::toInt($row['weight'] ?? 0),
            lengthInMillimeter: self::toInt($row['length'] ?? 0),
            widthInMillimeter: self::toInt($row['width'] ?? 0),
            heightInMillimeter: self::toInt($row['height'] ?? 0),
            hasTracking: (bool) self::toInt($row['tracking'] ?? 0),
            coverageIncludingAdditionalInsurance: self::toFloat($row['coverage'] ?? 0),
            additionalInsurance: self::toFloat($row['additional_insurance'] ?? 0),
            contractPrice: self::toFloat($row['price'] ?? 0),
        );
    }

    private static function toInt(mixed $value): int
    {
        return is_int($value) || is_string($value) ? (int) $value : 0;
    }

    private static function toFloat(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function toString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
