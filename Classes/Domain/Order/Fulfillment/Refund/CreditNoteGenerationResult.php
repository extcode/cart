<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\History\OrderChange;

/**
 * @internal
 */
final readonly class CreditNoteGenerationResult
{
    public function __construct(
        public CreditNoteGenerationOutcome $outcome,
        /**
         * The refund with its credit note number and date.
         */
        public ?Refund $refund = null,
        public bool $isNumberGenerated = false,
        /**
         * False if no document extension like cart_pdf attached a PDF.
         */
        public bool $isPdfGenerated = false,
        public ?OrderChange $orderChange = null,
    ) {
    }

    public function isGenerated(): bool
    {
        return $this->outcome === CreditNoteGenerationOutcome::Generated;
    }
}
