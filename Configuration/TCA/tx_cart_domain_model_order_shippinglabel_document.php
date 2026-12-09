<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocumentType;

defined('TYPO3') or die();

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

return [
    'ctrl' => [
        'title' => $_LLL . ':tx_cart_domain_model_order_shippinglabel_document',
        'label' => 'type',
        'label_alt' => 'title, media_type',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'hideTable' => true,
        'delete' => 'deleted',
        'enablecolumns' => [],
        'iconfile' => 'EXT:cart/Resources/Public/Icons/Order/Shipping.svg',
    ],
    'types' => [
        '1' => [
            'showitem' => 'type, title, media_type',
        ],
    ],
    'columns' => [
        'type' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel_document.type',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => array_map(
                    static fn (LabelDocumentType $type): array => [
                        'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel_document.type.' . $type->value,
                        'value' => $type->value,
                    ],
                    LabelDocumentType::cases()
                ),
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'title' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel_document.title',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
            ],
        ],
        'media_type' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel_document.media_type',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
            ],
        ],
        'shipping_label' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
        'content' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
    ],
];
