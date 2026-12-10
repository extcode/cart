<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelType;

defined('TYPO3') or die();

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

return [
    'ctrl' => [
        'title' => $_LLL . ':tx_cart_domain_model_order_shippinglabel',
        'label' => 'tracking_number',
        'label_alt' => 'carrier, type, status',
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
            'showitem' => 'type, status, carrier, parcel_option_title, tracking_number, carrier_reference, documents',
        ],
    ],
    'columns' => [
        'type' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.type',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => array_map(
                    static fn (ShippingLabelType $type): array => [
                        'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.type.' . $type->value,
                        'value' => $type->value,
                    ],
                    ShippingLabelType::cases()
                ),
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'status' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.status',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'readOnly' => 1,
                'items' => array_map(
                    static fn (ShippingLabelStatus $status): array => [
                        'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.status.' . $status->value,
                        'value' => $status->value,
                    ],
                    ShippingLabelStatus::cases()
                ),
                'size' => 1,
                'maxitems' => 1,
            ],
        ],
        'carrier' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.carrier',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
            ],
        ],
        'parcel_option_title' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.parcel_option_title',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
            ],
        ],
        'tracking_number' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.tracking_number',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
            ],
        ],
        'carrier_reference' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.carrier_reference',
            'config' => [
                'type' => 'input',
                'readOnly' => 1,
            ],
        ],
        'item' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
        'shipment' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
        'reversal' => [
            'config' => [
                'type' => 'passthrough',
            ],
        ],
        'documents' => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shippinglabel.documents',
            'config' => [
                'type' => 'inline',
                'readOnly' => 1,
                'foreign_table' => 'tx_cart_domain_model_order_shippinglabel_document',
                'foreign_field' => 'shipping_label',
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
    ],
];
