<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Model\Cart\CartCouponPercentage;

/*
 * A paid order with products in two tax classes and a coupon of 10 %:
 *
 *   2 × Book      42.80 (7 %, tax 2.80)
 *   1 × Mug       23.80 (19 %, tax 3.80)
 *   1 × Download  11.90 (19 %, tax 1.90, not shippable)
 *   3 × Pen       10.00 (19 %, tax 1.60)
 *   products      88.50
 *   coupon −10 %  −8.85 (7 %: −4.28 with tax −0.28, 19 %: −4.57 with tax −0.73)
 *   shipping       5.95 (19 %, tax 0.95)
 *   payment        1.19 (19 %, tax 0.19)
 *   total         86.79
 */
return [
    'tx_cart_domain_model_order_item' => [
        ['uid' => 1, 'pid' => 105, 'order_number' => 'O-1', 'products' => 4, 'discounts' => 1, 'shipping' => 1, 'payment' => 1, 'total_gross' => 86.79, 'total_net' => 74.78],
        ['uid' => 2, 'pid' => 105, 'order_number' => 'O-2', 'products' => 1, 'shipping' => 1, 'payment' => 1, 'total_gross' => 21.40],
    ],
    'tx_cart_domain_model_order_taxclass' => [
        ['uid' => 1, 'pid' => 105, 'item' => 1, 'title' => 'normal', 'value' => '19', 'calc' => 0.19],
        ['uid' => 2, 'pid' => 105, 'item' => 1, 'title' => 'reduced', 'value' => '7', 'calc' => 0.07],
        ['uid' => 3, 'pid' => 105, 'item' => 2, 'title' => 'reduced', 'value' => '7', 'calc' => 0.07],
    ],
    'tx_cart_domain_model_order_product' => [
        ['uid' => 11, 'pid' => 105, 'item' => 1, 'sku' => 'book', 'title' => 'Book', 'count' => 2, 'gross' => 42.80, 'net' => 40.00, 'tax' => 2.80, 'tax_class' => 2, 'shippable' => 1],
        ['uid' => 12, 'pid' => 105, 'item' => 1, 'sku' => 'mug', 'title' => 'Mug', 'count' => 1, 'gross' => 23.80, 'net' => 20.00, 'tax' => 3.80, 'tax_class' => 1, 'shippable' => 1],
        ['uid' => 13, 'pid' => 105, 'item' => 1, 'sku' => 'download', 'title' => 'Download', 'count' => 1, 'gross' => 11.90, 'net' => 10.00, 'tax' => 1.90, 'tax_class' => 1, 'shippable' => 0],
        ['uid' => 14, 'pid' => 105, 'item' => 1, 'sku' => 'pen', 'title' => 'Pen', 'count' => 3, 'gross' => 10.00, 'net' => 8.40, 'tax' => 1.60, 'tax_class' => 1, 'shippable' => 1],
        ['uid' => 21, 'pid' => 105, 'item' => 2, 'sku' => 'book', 'title' => 'Book', 'count' => 1, 'gross' => 21.40, 'net' => 20.00, 'tax' => 1.40, 'tax_class' => 3, 'shippable' => 1],
    ],
    'tx_cart_domain_model_order_discount' => [
        [
            'uid' => 5,
            'pid' => 105,
            'item' => 1,
            'title' => 'Coupon 10 %',
            'code' => 'TEN',
            'gross' => 8.85,
            'net' => 7.84,
            'tax' => 0.0,
            'tax_class' => 1,
            'coupon_type' => CartCouponPercentage::class,
            'taxes' => '{"2":0.28,"1":0.73}',
        ],
    ],
    'tx_cart_domain_model_order_shipping' => [
        ['uid' => 1, 'pid' => 105, 'item' => 1, 'name' => 'Standard', 'status' => 'open', 'gross' => 5.95, 'net' => 5.00, 'tax' => 0.95, 'tax_class' => 1],
        ['uid' => 2, 'pid' => 105, 'item' => 2, 'name' => 'Standard', 'status' => 'open'],
    ],
    'tx_cart_domain_model_order_payment' => [
        ['uid' => 1, 'pid' => 105, 'item' => 1, 'name' => 'Invoice', 'status' => 'paid', 'gross' => 1.19, 'net' => 1.00, 'tax' => 0.19, 'tax_class' => 1],
        ['uid' => 2, 'pid' => 105, 'item' => 2, 'name' => 'Prepayment', 'status' => 'open'],
    ],
];
