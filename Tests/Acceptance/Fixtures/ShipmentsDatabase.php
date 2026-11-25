<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Model\Order\BillingAddress;

/*
 * An order outside the period of the dashboard widgets and not paid, so the
 * shipments created by ShipmentCest do not change the widgets.
 */
$timestamp = (int) strtotime('-60 days 10:00');

return [
    'tx_cart_domain_model_order_item' => [
        [
            'uid' => 6,
            'pid' => 105,
            'crdate' => $timestamp,
            'billing_address' => 1,
            'payment' => 1,
            'shipping' => 1,
            'products' => 3,
            'order_number' => 'O-1006',
            'order_date' => $timestamp,
            'currency' => '€',
            'currency_code' => 'EUR',
            'currency_sign' => '€',
            'currency_translation' => '1',
            'total_net' => '50.00',
            'total_gross' => '59.50',
        ],
    ],
    'tx_cart_domain_model_order_address' => [
        [
            'uid' => 6,
            'pid' => 105,
            'item' => 6,
            'record_type' => '\\' . BillingAddress::class,
            'salutation' => 'Mrs',
            'first_name' => 'Customer',
            'last_name' => '6',
            'email' => 'customer-6@mail.example',
        ],
    ],
    'tx_cart_domain_model_order_payment' => [
        ['uid' => 6, 'pid' => 105, 'item' => 6, 'name' => 'Payment 6', 'status' => 'open'],
    ],
    'tx_cart_domain_model_order_shipping' => [
        ['uid' => 6, 'pid' => 105, 'item' => 6, 'name' => 'Shipping 6', 'status' => 'open'],
    ],
    'tx_cart_domain_model_order_taxclass' => [
        ['uid' => 6, 'pid' => 105, 'item' => 6, 'title' => 'normal', 'value' => '19', 'calc' => '0.19'],
    ],
    'tx_cart_domain_model_order_product' => [
        ['uid' => 61, 'pid' => 105, 'item' => 6, 'sku' => 'book', 'title' => 'Book', 'count' => 2, 'shippable' => 1, 'tax_class' => 6],
        ['uid' => 62, 'pid' => 105, 'item' => 6, 'sku' => 'mug', 'title' => 'Mug', 'count' => 1, 'shippable' => 1, 'tax_class' => 6],
        ['uid' => 63, 'pid' => 105, 'item' => 6, 'sku' => 'download', 'title' => 'Download', 'count' => 1, 'shippable' => 0, 'tax_class' => 6],
    ],
];
