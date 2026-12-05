<?php

declare(strict_types=1);

use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;

$_LLL = 'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf';

return [
    'payment' => [
        PaymentStatus::OPEN => [
            'label' => $_LLL . ':tx_cart_domain_model_order_payment.status.open',
        ],
        PaymentStatus::PENDING => [
            'label' => $_LLL . ':tx_cart_domain_model_order_payment.status.pending',
            'after' => [PaymentStatus::OPEN],
        ],
        PaymentStatus::PAID => [
            'label' => $_LLL . ':tx_cart_domain_model_order_payment.status.paid',
            'after' => [PaymentStatus::PENDING],
        ],
        PaymentStatus::PARTIALLY_REFUNDED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_payment.status.partially_refunded',
            'after' => [PaymentStatus::PAID],
            'before' => [PaymentStatus::REFUNDED],
        ],
        PaymentStatus::REFUNDED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_payment.status.refunded',
            'after' => [PaymentStatus::PARTIALLY_REFUNDED],
        ],
        PaymentStatus::CANCELED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_payment.status.canceled',
            'after' => [PaymentStatus::REFUNDED],
        ],
    ],
    'shipping' => [
        ShippingStatus::OPEN => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipping.status.open',
        ],
        ShippingStatus::ON_HOLD => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipping.status.on_hold',
            'after' => [ShippingStatus::OPEN],
        ],
        ShippingStatus::IN_PROCESS => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipping.status.in_process',
            'after' => [ShippingStatus::ON_HOLD],
        ],
        ShippingStatus::PARTIALLY_SHIPPED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipping.status.partially_shipped',
            'after' => [ShippingStatus::IN_PROCESS],
            'before' => [ShippingStatus::SHIPPED],
        ],
        ShippingStatus::SHIPPED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipping.status.shipped',
            'after' => [ShippingStatus::IN_PROCESS],
        ],
        ShippingStatus::NOT_REQUIRED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipping.status.not_required',
            'after' => [ShippingStatus::SHIPPED],
        ],
        ShippingStatus::CANCELED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipping.status.canceled',
            'after' => [ShippingStatus::NOT_REQUIRED],
        ],
    ],
    'shipment' => [
        ShipmentStatus::OPEN => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipment.status.open',
        ],
        ShipmentStatus::IN_PROCESS => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipment.status.in_process',
            'after' => [ShipmentStatus::OPEN],
        ],
        ShipmentStatus::SHIPPED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipment.status.shipped',
            'after' => [ShipmentStatus::IN_PROCESS],
        ],
        ShipmentStatus::DELIVERED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipment.status.delivered',
            'after' => [ShipmentStatus::SHIPPED],
        ],
        ShipmentStatus::CANCELED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_shipment.status.canceled',
            'after' => [ShipmentStatus::DELIVERED],
        ],
    ],
    'cancellation' => [
        CancellationStatus::REQUESTED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal.status.requested',
        ],
        CancellationStatus::ACCEPTED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal.status.accepted',
            'after' => [CancellationStatus::REQUESTED],
        ],
        CancellationStatus::REJECTED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal.status.rejected',
            'after' => [CancellationStatus::ACCEPTED],
        ],
    ],
    'return' => [
        ReturnStatus::REQUESTED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal.status.requested',
        ],
        ReturnStatus::RECEIVED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal.status.received',
            'after' => [ReturnStatus::REQUESTED],
        ],
        ReturnStatus::ACCEPTED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal.status.accepted',
            'after' => [ReturnStatus::RECEIVED],
        ],
        ReturnStatus::REJECTED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_reversal.status.rejected',
            'after' => [ReturnStatus::ACCEPTED],
        ],
    ],
    'refund' => [
        RefundStatus::PENDING => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.status.pending',
        ],
        RefundStatus::REFUNDED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.status.refunded',
            'after' => [RefundStatus::PENDING],
        ],
        RefundStatus::FAILED => [
            'label' => $_LLL . ':tx_cart_domain_model_order_refund.status.failed',
            'after' => [RefundStatus::REFUNDED],
        ],
    ],
];
