<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;

defined('TYPO3') or die();

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

$amountConfiguration = static fn (string $field): array => [
    'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.' . $field,
    'config' => [
        'type' => 'number',
        'readOnly' => 1,
        'size' => 30,
        'format' => 'decimal',
        'default' => 0.0,
    ],
];

return [
    'ctrl' => [
        'title' => $_LLL . ':tx_cart_domain_model_order_refund_line',
        'label' => 'type',
        'label_alt' => 'title, gross',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',

        'versioningWS' => true,
        'hideTable' => true,
        'delete' => 'deleted',
        'enablecolumns' => [],
        'iconfile' => 'EXT:cart/Resources/Public/Icons/Order/Product.svg',
    ],
    'types' => [
        '1' => [
            'showitem' => 'type, title, order_product, order_discount, count, gross, net, tax, tax_class',
        ],
    ],
    'columns' => [
        'type' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.type',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => array_map(
                    static fn (RefundLineType $type): array => [
                        'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.type.' . $type->value,
                        'value' => $type->value,
                    ],
                    RefundLineType::cases()
                ),
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'title' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.title',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
                'size' => 30,
            ],
        ],
        'order_product' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.order_product',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'foreign_table' => 'tx_cart_domain_model_order_product',
                'size' => 1,
                'minitems' => 0,
                'maxitems' => 1,
            ],
        ],
        'order_discount' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.order_discount',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'foreign_table' => 'tx_cart_domain_model_order_discount',
                'size' => 1,
                'minitems' => 0,
                'maxitems' => 1,
            ],
        ],
        'count' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.count',
            'config' => [
                'type' => 'number',
                'readOnly' => 1,
                'size' => 8,
                'default' => 0,
            ],
        ],
        'gross' => $amountConfiguration('gross'),
        'net' => $amountConfiguration('net'),
        'tax' => $amountConfiguration('tax'),
        'tax_class' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund_line.tax_class',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'foreign_table' => 'tx_cart_domain_model_order_taxclass',
                'size' => 1,
                'minitems' => 0,
                'maxitems' => 1,
            ],
        ],
        'refund' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
    ],
];
