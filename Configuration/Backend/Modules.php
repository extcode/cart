<?php

declare(strict_types=1);

use Extcode\Cart\Controller\Backend\Order\CreditNoteController;
use Extcode\Cart\Controller\Backend\Order\DocumentController;
use Extcode\Cart\Controller\Backend\Order\OrderController;
use Extcode\Cart\Controller\Backend\Order\PaymentController;
use Extcode\Cart\Controller\Backend\Order\RefundController;
use Extcode\Cart\Controller\Backend\Order\ReversalController;
use Extcode\Cart\Controller\Backend\Order\ShipmentController;
use Extcode\Cart\Controller\Backend\Order\ShippingController;
use Extcode\Cart\Controller\Backend\Order\ShippingLabelController;

$_LLL_be = 'LLL:EXT:cart/Resources/Private/Language/locallang_be.xlf:';

// Definitions for modules provided by EXT:cart
return [
    'cart_cart_main' => [
        'access' => '',
        'workspaces' => 'live',
        'path' => '/module/cart',
        'labels' => [
            'title' => $_LLL_be . 'tx_cart.module.main',
        ],
        'extensionName' => 'Cart',
        'iconIdentifier' => 'ext-cart-module',
        'navigationComponent' => '@typo3/backend/tree/page-tree-element',
    ],
    'cart_cart_orders' => [
        'parent' => 'cart_cart_main',
        'position' => ['before' => '*'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/cart/orders',
        'labels' => [
            'title' => $_LLL_be . 'tx_cart.module.orders',
        ],
        'extensionName' => 'Cart',
        'controllerActions' => [
            OrderController::class => 'list, export, show, generateNumber, generatePdfDocument, downloadPdfDocument',
            PaymentController::class => 'update',
            ShippingController::class => 'update',
            ShipmentController::class => 'create, update',
            ReversalController::class => 'create, update, updateProducts',
            RefundController::class => 'new, create, execute, update',
            CreditNoteController::class => 'create, download',
            DocumentController::class => 'download, create',
            ShippingLabelController::class => 'create, createReturn, cancel, download',
        ],
        'iconIdentifier' => 'ext-cart-module-order',
        'navigationComponent' => '@typo3/backend/tree/page-tree-element',
        'moduleData' => [
            'search' => [],
            // empty until the editor chooses a view, so a changed default applies to the others
            'listView' => '',
        ],
    ],
];
