<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Status\ServiceType;
use Extcode\Cart\Hooks\OrderStatusItemsProcFunc;

defined('TYPO3') or die();

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

$statusConfiguration = static fn (ServiceType $serviceType): array => [
    'config' => [
        'itemsProcConfig' => [
            'serviceType' => $serviceType->value,
        ],
    ],
];

return [
    'ctrl' => [
        'title' => $_LLL . ':tx_cart_domain_model_order_return',
        'label' => 'type',
        'label_alt' => 'status, return_number',
        'label_alt_force' => true,
        'type' => 'type',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',

        'versioningWS' => true,
        'hideTable' => true,
        'delete' => 'deleted',
        'enablecolumns' => [],
        'iconfile' => 'EXT:cart/Resources/Public/Icons/Order/Shipping.svg',
    ],
    'types' => [
        OrderReturnType::Cancellation->value => [
            'showitem' => 'type, status, reason, override_reason, note, products',
            'columnsOverrides' => [
                'status' => $statusConfiguration(ServiceType::Cancellation),
            ],
        ],
        OrderReturnType::Return->value => [
            'showitem' => 'type, status, return_number, received_date, reason, override_reason, note, products',
            'columnsOverrides' => [
                'status' => $statusConfiguration(ServiceType::Return),
            ],
        ],
    ],
    'columns' => [
        'type' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.type',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [
                    ['label' => $_LLL . ':tx_cart_domain_model_order_return.type.cancellation', 'value' => OrderReturnType::Cancellation->value],
                    ['label' => $_LLL . ':tx_cart_domain_model_order_return.type.return', 'value' => OrderReturnType::Return->value],
                ],
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'status' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.status',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [],
                'itemsProcFunc' => OrderStatusItemsProcFunc::class . '->addItems',
                'itemsProcConfig' => [
                    'serviceType' => ServiceType::Return->value,
                ],
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'reason' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.reason',
            'config' => [
                'type' => 'text',
                'readOnly' => 1,
                'cols' => 40,
                'rows' => 3,
            ],
        ],
        'return_number' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.return_number',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
                'size' => 30,
            ],
        ],
        'received_date' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.received_date',
            'config' => [
                'type' => 'datetime',
                'readOnly' => 1,
                'default' => 0,
            ],
        ],
        'override_reason' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.override_reason',
            'config' => [
                'type' => 'text',
                'readOnly' => 1,
                'cols' => 40,
                'rows' => 3,
            ],
        ],
        'note' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.note',
            'config' => [
                'type' => 'text',
                'readOnly' => 1,
                'cols' => 40,
                'rows' => 5,
            ],
        ],
        'products' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_return.products',
            'config' => [
                'type' => 'inline',
                'readOnly' => 1,
                'foreign_table' => 'tx_cart_domain_model_order_return_product',
                'foreign_field' => 'order_return',
                'maxitems' => 9999,
                'appearance' => [
                    'collapseAll' => 1,
                    'enabledControls' => [
                        'info' => false,
                        'new' => false,
                        'dragdrop' => false,
                        'sort' => false,
                        'hide' => false,
                        'delete' => false,
                        'localize' => false,
                    ],
                ],
            ],
        ],
        'item' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
    ],
];
