<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Document\DocumentSubject;

/**
 * No Extbase model: refunds are only written by services in database
 * transactions.
 *
 * @internal
 */
final readonly class Refund implements DocumentSubject
{
    public const DOCUMENT_TYPE = 'creditNote';

    public function __construct(
        public int $orderItemUid,
        public string $status,
        /**
         * @var list<RefundLine>
         */
        public array $lines = [],
        /**
         * The cancellation or return the refund belongs to, 0 for none.
         */
        public int $reversalUid = 0,
        /**
         * The id of the refund at the payment provider.
         */
        public string $transactionId = '',
        public string $creditNoteNumber = '',
        public ?DateTimeImmutable $creditNoteDate = null,
        public string $note = '',
        /**
         * Why the refund was created although a check failed or a listener vetoed.
         */
        public string $overrideReason = '',
        public int $uid = 0,
    ) {
    }

    public function isFinal(): bool
    {
        return RefundStatus::isFinal($this->status);
    }

    public function withStatus(string $status): self
    {
        return new self(
            $this->orderItemUid,
            $status,
            $this->lines,
            $this->reversalUid,
            $this->transactionId,
            $this->creditNoteNumber,
            $this->creditNoteDate,
            $this->note,
            $this->overrideReason,
            $this->uid,
        );
    }

    public function withOverrideReason(string $overrideReason): self
    {
        return new self(
            $this->orderItemUid,
            $this->status,
            $this->lines,
            $this->reversalUid,
            $this->transactionId,
            $this->creditNoteNumber,
            $this->creditNoteDate,
            $this->note,
            $overrideReason,
            $this->uid,
        );
    }

    public function withCreditNote(string $creditNoteNumber, DateTimeImmutable $creditNoteDate): self
    {
        return new self(
            $this->orderItemUid,
            $this->status,
            $this->lines,
            $this->reversalUid,
            $this->transactionId,
            $creditNoteNumber,
            $creditNoteDate,
            $this->note,
            $this->overrideReason,
            $this->uid,
        );
    }

    public function getGross(): float
    {
        return self::sum(array_map(static fn (RefundLine $line): float => $line->gross, $this->lines));
    }

    public function getNet(): float
    {
        return self::sum(array_map(static fn (RefundLine $line): float => $line->net, $this->lines));
    }

    public function getOrderChangeSubject(): string
    {
        return 'refund:' . $this->uid;
    }

    public function getOrderItemUid(): int
    {
        return $this->orderItemUid;
    }

    public function getDocumentType(): string
    {
        return self::DOCUMENT_TYPE;
    }

    public function getDocumentNumber(): string
    {
        return $this->creditNoteNumber;
    }

    public function getDocumentDate(): ?DateTimeImmutable
    {
        return $this->creditNoteDate;
    }

    /**
     * @return list<RefundLine>
     */
    public function getDocumentLines(): array
    {
        return $this->lines;
    }

    /**
     * @param list<float> $amounts
     */
    private static function sum(array $amounts): float
    {
        // the precision of the database columns, avoids float artifacts like 0.30000000000000004
        return round(array_sum($amounts), 5);
    }
}
