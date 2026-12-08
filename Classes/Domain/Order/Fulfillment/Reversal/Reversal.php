<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;

/**
 * A cancellation or a return of ordered products. No Extbase model: they are
 * only written by services in database transactions. "Return" alone is a
 * reserved word in PHP and MySQL.
 *
 * @internal
 */
final readonly class Reversal
{
    public function __construct(
        public int $orderItemUid,
        public ReversalType $type,
        public string $status,
        /**
         * @var list<ReversalProduct>
         */
        public array $products = [],
        public string $reason = '',
        public string $returnNumber = '',
        public ?DateTimeImmutable $receivedDate = null,
        /**
         * Why a product was canceled or returned although it is not cancelable or not returnable.
         */
        public string $overrideReason = '',
        public string $note = '',
        public int $uid = 0,
    ) {
    }

    public function getOrderChangeSubject(): string
    {
        return 'reversal:' . $this->uid;
    }

    public function isAccepted(): bool
    {
        // the identifiers of the cancellation and the return status are the same
        return $this->status === ReturnStatus::ACCEPTED;
    }

    public function isRejected(): bool
    {
        return $this->status === ReturnStatus::REJECTED;
    }

    public function isFinal(): bool
    {
        return ReturnStatus::isFinal($this->status);
    }

    public function withStatusChangedAt(string $status, DateTimeImmutable $date): self
    {
        $isReceived = $this->type === ReversalType::Return && $status === ReturnStatus::RECEIVED;

        return new self(
            $this->orderItemUid,
            $this->type,
            $status,
            $this->products,
            $this->reason,
            $this->returnNumber,
            $this->receivedDate ?? ($isReceived ? $date : null),
            $this->overrideReason,
            $this->note,
            $this->uid,
        );
    }

    public function withOverrideReason(string $overrideReason): self
    {
        return new self(
            $this->orderItemUid,
            $this->type,
            $this->status,
            $this->products,
            $this->reason,
            $this->returnNumber,
            $this->receivedDate,
            $overrideReason,
            $this->note,
            $this->uid,
        );
    }
}
