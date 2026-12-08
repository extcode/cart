<?php

declare(strict_types=1);

namespace Extcode\Cart\Event\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Cart\Cart;
use Extcode\Cart\Domain\Model\Order\Item as OrderItem;
use Extcode\Cart\Domain\Order\Document\DocumentSubject;
use Psr\EventDispatcher\StoppableEventInterface;

final class NumberGeneratorEvent implements NumberGeneratorEventInterface, StoppableEventInterface
{
    protected array $onlyGenerateNumberOfType = [];

    private bool $isPropagationStopped = false;

    public function __construct(
        private readonly Cart $cart,
        private readonly OrderItem $orderItem,
        private array $settings = [],
        private ?DocumentSubject $documentSubject = null
    ) {
    }

    public function getCart(): Cart
    {
        return $this->cart;
    }

    public function getOrderItem(): OrderItem
    {
        return $this->orderItem;
    }

    public function getSettings(): array
    {
        return $this->settings;
    }

    public function setSettings(array $settings): void
    {
        $this->settings = $settings;
    }

    /**
     * The subject to generate the number for, e.g. a refund for its credit note number; null for the numbers of the order.
     *
     * @internal
     */
    public function getDocumentSubject(): ?DocumentSubject
    {
        return $this->documentSubject;
    }

    /**
     * For listeners which stored a generated number at the subject.
     *
     * @internal
     */
    public function setDocumentSubject(DocumentSubject $documentSubject): void
    {
        $this->documentSubject = $documentSubject;
    }

    public function setPropagationStopped(bool $isPropagationStopped): void
    {
        $this->isPropagationStopped = $isPropagationStopped;
    }

    public function isPropagationStopped(): bool
    {
        return $this->isPropagationStopped;
    }

    public function getOnlyGenerateNumberOfType(): array
    {
        return $this->onlyGenerateNumberOfType;
    }

    public function setOnlyGenerateNumberOfType(array $onlyGenerateNumberOfType): void
    {
        $this->onlyGenerateNumberOfType = $onlyGenerateNumberOfType;
    }
}
