<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\History;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * The types of the changes of an order written by EXT:cart. Other extensions
 * write their own types, the type is a plain string.
 */
final class OrderChangeType
{
    public const PAYMENT_STATUS = 'payment_status';

    public const SHIPPING_STATUS = 'shipping_status';

    public const SHIPMENT_STATUS = 'shipment_status';

    public const CANCELLATION_STATUS = 'cancellation_status';

    public const RETURN_STATUS = 'return_status';

    public const REFUND_STATUS = 'refund_status';

    /**
     * A credit note of a refund was generated, the new value is its number.
     */
    public const CREDIT_NOTE = 'credit_note';

    /**
     * A refund was executed at the payment provider, the new value is the
     * outcome, e.g. "failed".
     */
    public const REFUND_EXECUTION = 'refund_execution';

    /**
     * The condition or the restock flag of products of a cancellation or return.
     */
    public const REVERSAL_PRODUCTS = 'reversal_products';

    public const SHIPPING_LABEL = 'shipping_label';
}
