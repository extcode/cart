<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Model\Order\BillingAddress;

/*
 * An order outside the period of the dashboard widgets and not paid, so the
 * cancellations and returns created by OrderReturnCest do not change the
 * widgets. One of the two books is shipped already.
 */
$timestamp = (int) strtotime('-60 days 10:00');

return [
    'tx_cart_domain_model_order_item' => [
        [
            'uid' => 7,
            'pid' => 105,
            'crdate' => $timestamp,
            'billing_address' => 1,
            'payment' => 1,
            'shipping' => 1,
            'products' => 2,
            'shipments' => 1,
            'order_number' => 'O-1007',
            'order_date' => $timestamp,
            'currency' => '€',
            'currency_code' => 'EUR',
            'currency_sign' => '€',
            'currency_translation' => '1',
            'total_net' => '40.00',
            'total_gross' => '47.60',
        ],
    ],
    'tx_cart_domain_model_order_address' => [
        [
            'uid' => 7,
            'pid' => 105,
            'item' => 7,
            'record_type' => '\\' . BillingAddress::class,
            'salutation' => 'Mrs',
            'first_name' => 'Customer',
            'last_name' => '7',
            'email' => 'customer-7@mail.example',
        ],
    ],
    'tx_cart_domain_model_order_payment' => [
        ['uid' => 7, 'pid' => 105, 'item' => 7, 'name' => 'Payment 7', 'status' => 'open'],
    ],
    'tx_cart_domain_model_order_shipping' => [
        ['uid' => 7, 'pid' => 105, 'item' => 7, 'name' => 'Shipping 7', 'status' => 'partially_shipped'],
    ],
    'tx_cart_domain_model_order_taxclass' => [
        ['uid' => 7, 'pid' => 105, 'item' => 7, 'title' => 'normal', 'value' => '19', 'calc' => '0.19'],
    ],
    'tx_cart_domain_model_order_product' => [
        ['uid' => 71, 'pid' => 105, 'item' => 7, 'sku' => 'book', 'title' => 'Book', 'count' => 2, 'shippable' => 1, 'tax_class' => 7],
        ['uid' => 72, 'pid' => 105, 'item' => 7, 'sku' => 'mug', 'title' => 'Mug', 'count' => 1, 'shippable' => 1, 'tax_class' => 7],
    ],
    'tx_cart_domain_model_order_shipment' => [
        ['uid' => 7, 'pid' => 105, 'item' => 7, 'status' => 'shipped', 'products' => 1, 'shipped_date' => $timestamp],
    ],
    'tx_cart_domain_model_order_shipment_product' => [
        ['uid' => 7, 'pid' => 105, 'shipment' => 7, 'order_product' => 71, 'count' => 1],
    ],
];
