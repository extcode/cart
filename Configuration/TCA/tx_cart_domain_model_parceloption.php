<?php

declare(strict_types=1);

use Extcode\Cart\Hooks\ParcelOptionItemsProcFunc;

defined('TYPO3') or die();

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

return [
    'ctrl' => [
        'title' => $_LLL . ':tx_cart_domain_model_parceloption',
        'label' => 'title',
        'label_alt' => 'carrier',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'sortby' => 'sorting',
        'delete' => 'deleted',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        'iconfile' => 'EXT:cart/Resources/Public/Icons/Order/Shipping.svg',
    ],
    'types' => [
        '1' => [
            'showitem' => '
                hidden, title, carrier, product, services,
                --palette--;' . $_LLL . ':tx_cart_domain_model_parceloption.palette.parcel;parcel,
                --palette--;' . $_LLL . ':tx_cart_domain_model_parceloption.palette.suggestion;suggestion,
            ',
        ],
    ],
    'palettes' => [
        'parcel' => [
            'showitem' => 'weight, --linebreak--, length, width, height',
        ],
        'suggestion' => [
            'showitem' => 'price, tracking, --linebreak--, coverage, additional_insurance',
        ],
    ],
    'columns' => [
        'hidden' => [
            'label' => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.hidden',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
        'title' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.title',
            'config' => [
                'type' => 'input',
                'size' => 30,
                'required' => true,
                'eval' => 'trim',
            ],
        ],
        'carrier' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.carrier',
            'onChange' => 'reload',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => '', 'value' => ''],
                ],
                'itemsProcFunc' => ParcelOptionItemsProcFunc::class . '->addCarriers',
                'required' => true,
            ],
        ],
        'product' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.product',
            'displayCond' => 'FIELD:carrier:REQ:true',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [],
                'itemsProcFunc' => ParcelOptionItemsProcFunc::class . '->addProducts',
                'required' => true,
            ],
        ],
        'services' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.services',
            'displayCond' => 'FIELD:carrier:REQ:true',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectCheckBox',
                'items' => [],
                'itemsProcFunc' => ParcelOptionItemsProcFunc::class . '->addServices',
            ],
        ],
        'weight' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.weight',
            'description' => $_LLL . ':tx_cart_domain_model_parceloption.weight.description',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'required' => true,
                'range' => [
                    'lower' => 1,
                ],
            ],
        ],
        'length' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.length',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'default' => 0,
            ],
        ],
        'width' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.width',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'default' => 0,
            ],
        ],
        'height' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.height',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'default' => 0,
            ],
        ],
        'price' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.price',
            'description' => $_LLL . ':tx_cart_domain_model_parceloption.price.description',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'size' => 10,
                'default' => 0.0,
            ],
        ],
        'tracking' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.tracking',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
        'coverage' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.coverage',
            'description' => $_LLL . ':tx_cart_domain_model_parceloption.coverage.description',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'size' => 10,
                'default' => 0.0,
            ],
        ],
        'additional_insurance' => [
            'label' => $_LLL . ':tx_cart_domain_model_parceloption.additional_insurance',
            'description' => $_LLL . ':tx_cart_domain_model_parceloption.additional_insurance.description',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'size' => 10,
                'default' => 0.0,
            ],
        ],
    ],
];
