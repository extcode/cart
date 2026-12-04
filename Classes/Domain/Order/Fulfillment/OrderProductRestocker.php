<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Event\Order\RestockOrderProductsEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class OrderProductRestocker
{
    private const ORDER_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_product';

    public function __construct(
        private ConnectionPool $connectionPool,
        private OrderReturnRepository $orderReturnRepository,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @return list<string> the errors of the listeners
     */
    public function restockIfAccepted(OrderReturn $orderReturn): array
    {
        if (!$orderReturn->isAccepted()) {
            return [];
        }

        // the given cancellation or return may lack its products, e.g. when only its status is changed
        $storedOrderReturn = $this->orderReturnRepository->findByUid($orderReturn->uid) ?? $orderReturn;
        $orderReturnProducts = array_values(array_filter(
            $storedOrderReturn->products,
            static fn (OrderReturnProduct $orderReturnProduct): bool => $orderReturnProduct->isRestocked
        ));
        if ($orderReturnProducts === []) {
            return [];
        }

        $orderProductRows = $this->findOrderProductRows(
            array_map(static fn (OrderReturnProduct $orderReturnProduct): int => $orderReturnProduct->orderProductUid, $orderReturnProducts)
        );
        $restockOrderProductsEvent = new RestockOrderProductsEvent(
            $storedOrderReturn,
            array_map(
                static fn (OrderReturnProduct $orderReturnProduct): RestockProduct => new RestockProduct(
                    orderProductUid: $orderReturnProduct->orderProductUid,
                    count: $orderReturnProduct->count,
                    productType: self::toString($orderProductRows[$orderReturnProduct->orderProductUid]['product_type'] ?? ''),
                    productId: self::toInt($orderProductRows[$orderReturnProduct->orderProductUid]['product_id'] ?? 0),
                    beVariantIdentifier: self::toString($orderProductRows[$orderReturnProduct->orderProductUid]['be_variant_identifier'] ?? ''),
                    sku: self::toString($orderProductRows[$orderReturnProduct->orderProductUid]['sku'] ?? ''),
                    condition: $orderReturnProduct->condition,
                ),
                $orderReturnProducts
            )
        );
        $this->eventDispatcher->dispatch($restockOrderProductsEvent);

        return $restockOrderProductsEvent->getErrors();
    }

    /**
     * @param list<int> $orderProductUids
     *
     * @return array<int, array<string, mixed>>
     */
    private function findOrderProductRows(array $orderProductUids): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_PRODUCT_TABLE_NAME);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', 'product_type', 'product_id', 'be_variant_identifier', 'sku')
            ->from(self::ORDER_PRODUCT_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($orderProductUids, Connection::PARAM_INT_ARRAY))
            )
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $orderProductRows = [];
        foreach ($rows as $row) {
            $orderProductRows[self::toInt($row['uid'] ?? 0)] = $row;
        }

        return $orderProductRows;
    }

    private static function toInt(mixed $value): int
    {
        return is_int($value) || is_string($value) ? (int) $value : 0;
    }

    private static function toString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
