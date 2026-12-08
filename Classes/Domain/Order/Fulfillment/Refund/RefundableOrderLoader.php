<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Cart\CartCouponPercentage;
use InvalidArgumentException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Reads the order with DBAL, so the amounts are current within the
 * transaction of a refund.
 *
 * @internal
 */
final readonly class RefundableOrderLoader
{
    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    public function __construct(
        private ConnectionPool $connectionPool,
        private RefundRepository $refundRepository,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function load(int $orderItemUid): RefundableOrder
    {
        $orderItemRow = $this->fetchRows(self::ORDER_ITEM_TABLE_NAME, 'uid', $orderItemUid)[0]
            ?? throw new InvalidArgumentException('The order item ' . $orderItemUid . ' does not exist.', 1796600001);
        $paymentRow = $this->fetchRows('tx_cart_domain_model_order_payment', 'item', $orderItemUid)[0] ?? null;
        $shippingRow = $this->fetchRows('tx_cart_domain_model_order_shipping', 'item', $orderItemUid)[0] ?? null;

        $products = [];
        foreach ($this->fetchRows('tx_cart_domain_model_order_product', 'item', $orderItemUid) as $row) {
            $uid = self::toInt($row['uid'] ?? 0);
            $products[$uid] = new RefundableProduct(
                uid: $uid,
                title: self::toString($row['title'] ?? ''),
                count: self::toInt($row['count'] ?? 0),
                gross: self::toFloat($row['gross'] ?? 0),
                net: self::toFloat($row['net'] ?? 0),
                tax: self::toFloat($row['tax'] ?? 0),
                taxClassUid: self::toInt($row['tax_class'] ?? 0),
                isShippable: (bool) self::toInt($row['shippable'] ?? 1),
            );
        }

        $discounts = [];
        foreach ($this->fetchRows('tx_cart_domain_model_order_discount', 'item', $orderItemUid) as $row) {
            // cart stores coupons positive, orders imported from elsewhere may store them negative
            $discounts[] = new RefundableDiscount(
                uid: self::toInt($row['uid'] ?? 0),
                title: self::toString($row['title'] ?? ''),
                gross: abs(self::toFloat($row['gross'] ?? 0)),
                tax: abs(self::toFloat($row['tax'] ?? 0)),
                taxClassUid: self::toInt($row['tax_class'] ?? 0),
                isPercentage: ltrim(self::toString($row['coupon_type'] ?? ''), '\\') === CartCouponPercentage::class,
                taxes: self::decodeTaxes(self::toString($row['taxes'] ?? '')),
            );
        }

        $taxClassTitles = [];
        $taxClasses = [];
        foreach ($this->fetchRows('tx_cart_domain_model_order_taxclass', 'item', $orderItemUid) as $row) {
            $taxClasses[self::toInt($row['uid'] ?? 0)] = self::toFloat($row['calc'] ?? 0);
            $taxClassTitles[self::toInt($row['uid'] ?? 0)] = self::toString($row['title'] ?? '');
        }

        return new RefundableOrder(
            orderItemUid: $orderItemUid,
            pid: self::toInt($orderItemRow['pid'] ?? 0),
            paymentStatus: self::toString($paymentRow['status'] ?? ''),
            totalGross: self::toFloat($orderItemRow['total_gross'] ?? 0),
            products: $products,
            discounts: $discounts,
            shipping: $shippingRow === null ? null : self::mapService($shippingRow),
            payment: $paymentRow === null ? null : self::mapService($paymentRow),
            taxClasses: $taxClasses,
            refunds: array_values(array_filter(
                $this->refundRepository->findByOrderItem($orderItemUid),
                static fn (Refund $refund): bool => $refund->status !== RefundStatus::FAILED
            )),
            taxClassTitles: $taxClassTitles,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchRows(string $table, string $field, int $value): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);

        return $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq($field, $queryBuilder->createNamedParameter($value, Connection::PARAM_INT)))
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function mapService(array $row): RefundableService
    {
        return new RefundableService(
            title: self::toString($row['name'] ?? ''),
            gross: self::toFloat($row['gross'] ?? 0),
            net: self::toFloat($row['net'] ?? 0),
            tax: self::toFloat($row['tax'] ?? 0),
            taxClassUid: self::toInt($row['tax_class'] ?? 0),
        );
    }

    /**
     * @return array<int, float>
     */
    private static function decodeTaxes(string $json): array
    {
        $decoded = $json === '' ? null : json_decode($json, true);
        $taxes = [];
        foreach (is_array($decoded) ? $decoded : [] as $taxClassUid => $tax) {
            if (is_numeric($taxClassUid) && is_numeric($tax)) {
                $taxes[(int) $taxClassUid] = abs((float) $tax);
            }
        }

        return $taxes;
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
