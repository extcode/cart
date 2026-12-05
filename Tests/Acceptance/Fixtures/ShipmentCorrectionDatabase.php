<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Model\Order\BillingAddress;

/*
 * An order outside the period of the dashboard widgets and not paid, so the
 * correction made by ShipmentCorrectionCest does not change the widgets. Its
 * book is shipped by mistake.
 */
$timestamp = (int) strtotime('-60 days 10:00');

return [
    'tx_cart_domain_model_order_item' => [
        [
            'uid' => 8,
            'pid' => 105,
            'crdate' => $timestamp,
            'billing_address' => 1,
            'payment' => 1,
            'shipping' => 1,
            'products' => 1,
            'shipments' => 1,
            'order_number' => 'O-1008',
            'order_date' => $timestamp,
            'currency' => '€',
            'currency_code' => 'EUR',
            'currency_sign' => '€',
            'currency_translation' => '1',
            'total_net' => '20.00',
            'total_gross' => '23.80',
        ],
    ],
    'tx_cart_domain_model_order_address' => [
        [
            'uid' => 8,
            'pid' => 105,
            'item' => 8,
            'record_type' => '\\' . BillingAddress::class,
            'salutation' => 'Mrs',
            'first_name' => 'Customer',
            'last_name' => '8',
            'email' => 'customer-8@mail.example',
        ],
    ],
    'tx_cart_domain_model_order_payment' => [
        ['uid' => 8, 'pid' => 105, 'item' => 8, 'name' => 'Payment 8', 'status' => 'open'],
    ],
    'tx_cart_domain_model_order_shipping' => [
        ['uid' => 8, 'pid' => 105, 'item' => 8, 'name' => 'Shipping 8', 'status' => 'shipped'],
    ],
    'tx_cart_domain_model_order_taxclass' => [
        ['uid' => 8, 'pid' => 105, 'item' => 8, 'title' => 'normal', 'value' => '19', 'calc' => '0.19'],
    ],
    'tx_cart_domain_model_order_product' => [
        ['uid' => 81, 'pid' => 105, 'item' => 8, 'sku' => 'book', 'title' => 'Book', 'count' => 1, 'shippable' => 1, 'tax_class' => 8],
    ],
    'tx_cart_domain_model_order_shipment' => [
        ['uid' => 8, 'pid' => 105, 'item' => 8, 'status' => 'shipped', 'products' => 1, 'shipped_date' => $timestamp],
    ],
    'tx_cart_domain_model_order_shipment_product' => [
        ['uid' => 8, 'pid' => 105, 'shipment' => 8, 'order_product' => 81, 'count' => 1],
    ],
];
