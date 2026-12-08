<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
enum CreditNoteGenerationOutcome
{
    case Generated;

    /**
     * A failed refund refunds nothing, so there is nothing to credit.
     */
    case RefundFailed;

    /**
     * The credit note references the invoice, so the order needs an invoice
     * number first.
     */
    case NoInvoiceNumber;

    /**
     * No listener of the NumberGeneratorEvent generated a credit note number.
     */
    case NoNumber;
}
