<?php

declare(strict_types=1);

return [
    'tx_cart_domain_model_order_item' => [
        ['uid' => 1, 'pid' => 105, 'order_number' => 'O-1', 'products' => 3, 'shipping' => 1],
        ['uid' => 2, 'pid' => 105, 'order_number' => 'O-2', 'products' => 1, 'shipping' => 1],
        ['uid' => 3, 'pid' => 105, 'order_number' => 'O-3', 'products' => 1, 'shipping' => 1],
        ['uid' => 4, 'pid' => 105, 'order_number' => 'O-4', 'products' => 1, 'shipping' => 1, 'shipments' => 1],
        ['uid' => 5, 'pid' => 105, 'order_number' => 'O-5', 'products' => 1, 'shipping' => 1, 'deleted' => 1],
        ['uid' => 6, 'pid' => 105, 'order_number' => 'O-6', 'products' => 1, 'shipping' => 1],
    ],
    'tx_cart_domain_model_order_shipping' => [
        ['uid' => 1, 'pid' => 105, 'item' => 1, 'name' => 'Standard', 'status' => 'shipped'],
        ['uid' => 2, 'pid' => 105, 'item' => 2, 'name' => 'Standard', 'status' => 'shipped'],
        ['uid' => 3, 'pid' => 105, 'item' => 3, 'name' => 'Standard', 'status' => 'in_process'],
        ['uid' => 4, 'pid' => 105, 'item' => 4, 'name' => 'Standard', 'status' => 'shipped'],
        ['uid' => 5, 'pid' => 105, 'item' => 5, 'name' => 'Standard', 'status' => 'shipped'],
        ['uid' => 6, 'pid' => 105, 'item' => 6, 'name' => 'Standard', 'status' => 'shipped'],
    ],
    'tx_cart_domain_model_order_product' => [
        ['uid' => 11, 'pid' => 105, 'item' => 1, 'sku' => 'book', 'count' => 3, 'shippable' => 1],
        ['uid' => 12, 'pid' => 105, 'item' => 1, 'sku' => 'mug', 'count' => 1, 'shippable' => 1],
        ['uid' => 13, 'pid' => 105, 'item' => 1, 'sku' => 'download', 'count' => 1, 'shippable' => 0],
        ['uid' => 21, 'pid' => 105, 'item' => 2, 'sku' => 'download', 'count' => 1, 'shippable' => 0],
        ['uid' => 31, 'pid' => 105, 'item' => 3, 'sku' => 'book', 'count' => 1, 'shippable' => 1],
        ['uid' => 41, 'pid' => 105, 'item' => 4, 'sku' => 'book', 'count' => 1, 'shippable' => 1],
        ['uid' => 51, 'pid' => 105, 'item' => 5, 'sku' => 'book', 'count' => 1, 'shippable' => 1],
        ['uid' => 61, 'pid' => 105, 'item' => 6, 'sku' => 'book', 'count' => 2, 'shippable' => 1],
    ],
    'tx_cart_domain_model_order_shipment' => [
        ['uid' => 1, 'pid' => 105, 'item' => 4, 'status' => 'canceled', 'products' => 1],
    ],
    'tx_cart_domain_model_order_shipment_product' => [
        ['uid' => 1, 'pid' => 105, 'shipment' => 1, 'order_product' => 41, 'count' => 1],
    ],
    'tx_cart_domain_model_order_change' => [
        ['uid' => 1, 'item' => 1, 'type' => 'shipping_status', 'old_value' => 'open', 'new_value' => 'shipped', 'crdate' => 1767000000, 'source' => 'backend'],
        ['uid' => 2, 'item' => 1, 'type' => 'shipping_status', 'old_value' => 'shipped', 'new_value' => 'in_process', 'crdate' => 1767100000, 'source' => 'backend'],
        ['uid' => 3, 'item' => 1, 'type' => 'shipping_status', 'old_value' => 'in_process', 'new_value' => 'shipped', 'crdate' => 1767200000, 'source' => 'backend'],
        ['uid' => 4, 'item' => 1, 'type' => 'payment_status', 'old_value' => 'open', 'new_value' => 'paid', 'crdate' => 1767300000, 'source' => 'backend'],
    ],
];
