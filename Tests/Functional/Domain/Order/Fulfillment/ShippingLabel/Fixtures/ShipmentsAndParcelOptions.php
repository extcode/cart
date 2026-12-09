<?php

declare(strict_types=1);

return [
    'tx_cart_domain_model_order_shipment' => [
        ['uid' => 1, 'pid' => 105, 'item' => 1, 'status' => 'open', 'products' => 1],
        ['uid' => 2, 'pid' => 105, 'item' => 1, 'status' => 'canceled', 'products' => 1],
        ['uid' => 3, 'pid' => 105, 'item' => 2, 'status' => 'open', 'products' => 1],
        ['uid' => 4, 'pid' => 105, 'item' => 1, 'status' => 'open', 'products' => 1],
    ],
    'tx_cart_domain_model_order_shipment_product' => [
        ['uid' => 1, 'pid' => 105, 'shipment' => 1, 'order_product' => 11, 'count' => 2],
        ['uid' => 2, 'pid' => 105, 'shipment' => 2, 'order_product' => 12, 'count' => 1],
        ['uid' => 3, 'pid' => 105, 'shipment' => 3, 'order_product' => 21, 'count' => 1],
        ['uid' => 4, 'pid' => 105, 'shipment' => 4, 'order_product' => 12, 'count' => 1],
    ],
    'tx_cart_domain_model_order_reversal' => [
        ['uid' => 1, 'pid' => 105, 'item' => 1, 'type' => 'return', 'status' => 'requested', 'products' => 1],
        ['uid' => 2, 'pid' => 105, 'item' => 1, 'type' => 'return', 'status' => 'accepted', 'products' => 1],
        ['uid' => 3, 'pid' => 105, 'item' => 1, 'type' => 'cancellation', 'status' => 'requested', 'products' => 1],
        ['uid' => 4, 'pid' => 105, 'item' => 2, 'type' => 'return', 'status' => 'requested', 'products' => 1],
        ['uid' => 5, 'pid' => 105, 'item' => 1, 'type' => 'return', 'status' => 'requested', 'products' => 2],
    ],
    'tx_cart_domain_model_order_reversal_product' => [
        ['uid' => 1, 'pid' => 105, 'reversal' => 1, 'order_product' => 11, 'count' => 1],
        ['uid' => 2, 'pid' => 105, 'reversal' => 2, 'order_product' => 11, 'count' => 1],
        ['uid' => 3, 'pid' => 105, 'reversal' => 3, 'order_product' => 12, 'count' => 1],
        ['uid' => 4, 'pid' => 105, 'reversal' => 4, 'order_product' => 21, 'count' => 1],
        ['uid' => 5, 'pid' => 105, 'reversal' => 5, 'order_product' => 11, 'count' => 1],
        ['uid' => 6, 'pid' => 105, 'reversal' => 5, 'order_product' => 12, 'count' => 1],
    ],
    'tx_cart_domain_model_parceloption' => [
        ['uid' => 1, 'pid' => 105, 'title' => 'Parcel up to 5 kg', 'carrier' => 'fake', 'product' => 'NATIONAL', 'services' => 'signature', 'weight' => 5000, 'tracking' => 1, 'coverage' => 500, 'price' => 5.49],
        ['uid' => 2, 'pid' => 105, 'title' => 'Uninstalled carrier', 'carrier' => 'uninstalled', 'product' => 'NATIONAL', 'weight' => 5000],
    ],
];
