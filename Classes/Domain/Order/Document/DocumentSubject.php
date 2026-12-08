<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Document;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;

/**
 * What a document of an order is generated for, if it is not the whole order,
 * e.g. the credit note of a refund. Documents of the whole order (order,
 * invoice, delivery) have no subject.
 *
 * @internal
 */
interface DocumentSubject
{
    public function getOrderItemUid(): int;

    /**
     * E.g. "creditNote", used like the types "order", "invoice" and "delivery".
     */
    public function getDocumentType(): string;

    public function getDocumentNumber(): string;

    public function getDocumentDate(): ?DateTimeImmutable;

    /**
     * @return list<object>
     */
    public function getDocumentLines(): array;
}
