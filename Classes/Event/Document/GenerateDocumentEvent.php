<?php

declare(strict_types=1);

namespace Extcode\Cart\Event\Document;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\Cart\Domain\Order\Document\DocumentSubject;
use Psr\EventDispatcher\StoppableEventInterface;

final class GenerateDocumentEvent implements StoppableEventInterface
{
    private bool $isPropagationStopped = false;

    public function __construct(
        private readonly OrderItem $orderItem,
        private readonly string $type,
        private readonly ?DocumentSubject $documentSubject = null
    ) {
    }

    public function getOrderItem(): OrderItem
    {
        return $this->orderItem;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * The subject of the document, e.g. a refund for a credit note; null for the documents of the whole order.
     *
     * @internal
     */
    public function getDocumentSubject(): ?DocumentSubject
    {
        return $this->documentSubject;
    }

    public function setPropagationStopped(bool $isPropagationStopped): void
    {
        $this->isPropagationStopped = $isPropagationStopped;
    }

    public function isPropagationStopped(): bool
    {
        return $this->isPropagationStopped;
    }
}
