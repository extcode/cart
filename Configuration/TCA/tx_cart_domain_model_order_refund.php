<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Order\Status\ServiceType;
use Extcode\Cart\Hooks\OrderStatusItemsProcFunc;

defined('TYPO3') or die();

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

$amountConfiguration = static fn (string $field): array => [
    'label' => $_LLL . ':tx_cart_domain_model_order_refund.' . $field,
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
        'title' => $_LLL . ':tx_cart_domain_model_order_refund',
        'label' => 'status',
        'label_alt' => 'gross, credit_note_number',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',

        'versioningWS' => true,
        'hideTable' => true,
        'delete' => 'deleted',
        'enablecolumns' => [],
        'iconfile' => 'EXT:cart/Resources/Public/Icons/Order/Payment.svg',
    ],
    'types' => [
        '1' => [
            'showitem' => 'status, gross, net, reversal, transaction_id, credit_note_number, credit_note_date, credit_note_pdfs, note, override_reason, refund_lines',
        ],
    ],
    'columns' => [
        'status' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.status',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [],
                'itemsProcFunc' => OrderStatusItemsProcFunc::class . '->addItems',
                'itemsProcConfig' => [
                    'serviceType' => ServiceType::Refund->value,
                ],
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'gross' => $amountConfiguration('gross'),
        'net' => $amountConfiguration('net'),
        'reversal' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.reversal',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => [
                    ['label' => '', 'value' => 0],
                ],
                'foreign_table' => 'tx_cart_domain_model_order_reversal',
                'size' => 1,
                'minitems' => 0,
                'maxitems' => 1,
            ],
        ],
        'transaction_id' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.transaction_id',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
                'size' => 30,
            ],
        ],
        'credit_note_number' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.credit_note_number',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
                'size' => 30,
            ],
        ],
        'credit_note_date' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.credit_note_date',
            'config' => [
                'type' => 'datetime',
                'format' => 'date',
                'readOnly' => 1,
                'default' => 0,
            ],
        ],
        'credit_note_pdfs' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.credit_note_pdfs',
            'config' => [
                'type' => 'file',
                'readOnly' => 1,
                'maxitems' => 99,
                'allowed' => ['pdf'],
            ],
        ],
        'note' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.note',
            'config' => [
                'type' => 'text',
                'readOnly' => 1,
                'cols' => 40,
                'rows' => 5,
            ],
        ],
        'override_reason' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.override_reason',
            'config' => [
                'type' => 'text',
                'readOnly' => 1,
                'cols' => 40,
                'rows' => 3,
            ],
        ],
        'refund_lines' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.refund_lines',
            'config' => [
                'type' => 'inline',
                'readOnly' => 1,
                'foreign_table' => 'tx_cart_domain_model_order_refund_line',
                'foreign_field' => 'refund',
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
