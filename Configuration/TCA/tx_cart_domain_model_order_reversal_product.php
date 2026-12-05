<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;

defined('TYPO3') or die();

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

return [
    'ctrl' => [
        'title' => $_LLL . ':tx_cart_domain_model_order_reversal_product',
        'label' => 'order_product',
        'label_alt' => 'count',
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
            'showitem' => 'order_product, count, restock, item_condition',
        ],
    ],
    'columns' => [
        'order_product' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal_product.order_product',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'foreign_table' => 'tx_cart_domain_model_order_product',
                'size' => 1,
                'minitems' => 0,
                'maxitems' => 1,
            ],
        ],
        'count' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal_product.count',
            'config' => [
                'type' => 'number',
                'readOnly' => 1,
                'size' => 8,
                'default' => 0,
            ],
        ],
        'restock' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal_product.restock',
            'config' => [
                'type' => 'check',
                'readOnly' => 1,
            ],
        ],
        'item_condition' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal_product.item_condition',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [
                    ['label' => '', 'value' => ''],
                    ['label' => $_LLL . ':tx_cart_domain_model_order_reversal_product.item_condition.new', 'value' => ItemCondition::New->value],
                    ['label' => $_LLL . ':tx_cart_domain_model_order_reversal_product.item_condition.used', 'value' => ItemCondition::Used->value],
                    ['label' => $_LLL . ':tx_cart_domain_model_order_reversal_product.item_condition.damaged', 'value' => ItemCondition::Damaged->value],
                ],
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'reversal' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
    ],
];
