<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Model\Order\BillingAddress;

/*
 * A paid order outside the period of the dashboard widgets: two books are
 * shipped, one of them came back with an accepted return.
 *
 *   2 × Book   42.80 (7 %)
 *   shipping    5.00 (19 %)
 *   total      47.80
 */
$timestamp = (int) strtotime('-60 days 10:00');

return [
    'tx_cart_domain_model_order_item' => [
        [
            'uid' => 9,
            'pid' => 105,
            'crdate' => $timestamp,
            'billing_address' => 1,
            'payment' => 1,
            'shipping' => 1,
            'products' => 1,
            'shipments' => 1,
            'reversals' => 1,
            'order_number' => 'O-1009',
            'invoice_number' => 'I-1009',
            'order_date' => $timestamp,
            'currency' => '€',
            'currency_code' => 'EUR',
            'currency_sign' => '€',
            'currency_translation' => '1',
            'total_net' => '44.20',
            'total_gross' => '47.80',
        ],
    ],
    'tx_cart_domain_model_order_address' => [
        [
            'uid' => 9,
            'pid' => 105,
            'item' => 9,
            'record_type' => '\\' . BillingAddress::class,
            'salutation' => 'Mrs',
            'first_name' => 'Customer',
            'last_name' => '9',
            'email' => 'customer-9@mail.example',
        ],
    ],
    'tx_cart_domain_model_order_payment' => [
        ['uid' => 9, 'pid' => 105, 'item' => 9, 'name' => 'Payment 9', 'status' => 'paid'],
    ],
    'tx_cart_domain_model_order_shipping' => [
        ['uid' => 9, 'pid' => 105, 'item' => 9, 'name' => 'Shipping 9', 'status' => 'shipped', 'gross' => '5.00', 'net' => '4.20', 'tax' => '0.80', 'tax_class' => 92],
    ],
    'tx_cart_domain_model_order_taxclass' => [
        ['uid' => 91, 'pid' => 105, 'item' => 9, 'title' => 'reduced', 'value' => '7', 'calc' => '0.07'],
        ['uid' => 92, 'pid' => 105, 'item' => 9, 'title' => 'normal', 'value' => '19', 'calc' => '0.19'],
    ],
    'tx_cart_domain_model_order_product' => [
        ['uid' => 91, 'pid' => 105, 'item' => 9, 'sku' => 'book', 'title' => 'Book', 'count' => 2, 'gross' => '42.80', 'net' => '40.00', 'tax' => '2.80', 'shippable' => 1, 'tax_class' => 91],
    ],
    'tx_cart_domain_model_order_shipment' => [
        ['uid' => 9, 'pid' => 105, 'item' => 9, 'status' => 'shipped', 'products' => 1, 'shipped_date' => $timestamp],
    ],
    'tx_cart_domain_model_order_shipment_product' => [
        ['uid' => 9, 'pid' => 105, 'shipment' => 9, 'order_product' => 91, 'count' => 2],
    ],
    'tx_cart_domain_model_order_reversal' => [
        ['uid' => 9, 'pid' => 105, 'item' => 9, 'type' => 'return', 'status' => 'accepted', 'return_number' => 'R-1009', 'products' => 1],
    ],
    'tx_cart_domain_model_order_reversal_product' => [
        ['uid' => 9, 'pid' => 105, 'reversal' => 9, 'order_product' => 91, 'count' => 1],
    ],
];
