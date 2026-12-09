<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order\Form;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundableOrder;

/**
 * The lines keep the suggested gross, net and tax, so an unchanged suggested
 * amount is refunded without rounding the remainders of the suggestion again.
 *
 * @internal
 */
final readonly class RefundForm
{
    public const AMOUNT_MODE_NET = 'net';

    public const AMOUNT_MODE_GROSS = 'gross';

    /**
     * @param array<array-key, mixed> $lines
     * @param array<array-key, mixed> $freeLine
     */
    public function __construct(
        public array $lines = [],
        public array $freeLine = [],
        public string $amountMode = '',
        public int $reversal = 0,
        public string $status = RefundStatus::PENDING,
        public string $transactionId = '',
        public string $creditNoteNumber = '',
        public string $creditNoteDate = '',
        public string $note = '',
        public string $overrideReason = '',
        public string $refundProvider = '',
    ) {
    }

    /**
     * @param list<RefundLine> $suggestedLines
     */
    public static function fromSuggestion(array $suggestedLines, string $amountMode, int $reversal): self
    {
        return new self(
            lines: array_map(
                static fn (RefundLine $line): array => self::createFormLine($line, $amountMode),
                $suggestedLines
            ),
            freeLine: self::normalizeLine(['type' => RefundLineType::Free->value]),
            amountMode: $amountMode,
            reversal: $reversal,
        );
    }

    public static function resolveAmountMode(string $amountMode, bool $isNetCart): string
    {
        if (in_array($amountMode, [self::AMOUNT_MODE_NET, self::AMOUNT_MODE_GROSS], true)) {
            return $amountMode;
        }

        return $isNetCart ? self::AMOUNT_MODE_NET : self::AMOUNT_MODE_GROSS;
    }

    public function normalize(bool $isNetCart): self
    {
        return new self(
            lines: array_values(array_filter(array_map(
                static fn (mixed $line): array => self::normalizeLine(is_array($line) ? $line : []),
                $this->lines
            ), self::isLine(...))),
            freeLine: self::normalizeLine([...$this->freeLine, 'type' => RefundLineType::Free->value]),
            amountMode: self::resolveAmountMode($this->amountMode, $isNetCart),
            reversal: $this->reversal,
            status: $this->status,
            transactionId: trim($this->transactionId),
            creditNoteNumber: trim($this->creditNoteNumber),
            creditNoteDate: trim($this->creditNoteDate),
            note: trim($this->note),
            overrideReason: trim($this->overrideReason),
            refundProvider: $this->refundProvider,
        );
    }

    public function getOtherAmountMode(): string
    {
        return $this->amountMode === self::AMOUNT_MODE_NET ? self::AMOUNT_MODE_GROSS : self::AMOUNT_MODE_NET;
    }

    /**
     * @return list<RefundLine>
     */
    public function createRefundLines(RefundableOrder $refundableOrder): array
    {
        $refundLines = [];
        foreach ([...$this->lines, $this->freeLine] as $line) {
            if (is_array($line) && !($line['remove'] ?? false) && self::toString($line['amount'] ?? '') !== '') {
                $refundLines[] = $this->createRefundLine($line, $refundableOrder);
            }
        }

        return $refundLines;
    }

    /**
     * @param list<RefundLine> $refundLines
     */
    public function createRefund(int $orderItemUid, array $refundLines): Refund
    {
        return new Refund(
            orderItemUid: $orderItemUid,
            // executed at the provider afterwards, the provider decides if it is refunded
            status: $this->refundProvider === '' ? $this->status : RefundStatus::PENDING,
            lines: $refundLines,
            reversalUid: $this->reversal,
            transactionId: $this->transactionId,
            creditNoteNumber: $this->creditNoteNumber,
            creditNoteDate: self::parseDate($this->creditNoteDate),
            note: $this->note,
            overrideReason: $this->overrideReason,
        );
    }

    public function getSuggestedGross(): float
    {
        $suggestedGross = 0.0;
        foreach ($this->lines as $line) {
            if (is_array($line) && !($line['remove'] ?? false)) {
                $suggestedGross += self::parseAmount(self::toString($line['suggestedGross'] ?? ''));
            }
        }

        return $suggestedGross;
    }

    /**
     * @return array<int, int>
     */
    public function getCountsOfProductLines(): array
    {
        $counts = [];
        foreach ($this->lines as $line) {
            if (is_array($line) && ($line['type'] ?? '') === RefundLineType::Product->value && !($line['remove'] ?? false)) {
                $orderProductUid = self::toInt($line['orderProductUid'] ?? 0);
                $counts[$orderProductUid] = ($counts[$orderProductUid] ?? 0) + self::toInt($line['count'] ?? 0);
            }
        }

        return $counts;
    }

    /**
     * @return array<string, mixed>
     */
    private static function createFormLine(RefundLine $line, string $amountMode): array
    {
        return [
            'type' => $line->type->value,
            'title' => $line->title,
            'count' => $line->count,
            'orderProductUid' => $line->orderProductUid,
            'orderDiscountUid' => $line->orderDiscountUid,
            'taxClassUid' => $line->taxClassUid,
            'amount' => self::formatAmount($amountMode === self::AMOUNT_MODE_NET ? $line->net : $line->gross),
            'suggestedGross' => self::formatAmount($line->gross),
            'suggestedNet' => self::formatAmount($line->net),
            'suggestedTax' => self::formatAmount($line->tax),
            'remove' => false,
        ];
    }

    /**
     * @param array<array-key, mixed> $line
     *
     * @return array<string, mixed>
     */
    private static function normalizeLine(array $line): array
    {
        return [
            'type' => self::toString($line['type'] ?? ''),
            'title' => trim(self::toString($line['title'] ?? '')),
            'count' => self::toInt($line['count'] ?? 0),
            'orderProductUid' => self::toInt($line['orderProductUid'] ?? 0),
            'orderDiscountUid' => self::toInt($line['orderDiscountUid'] ?? 0),
            'taxClassUid' => self::toInt($line['taxClassUid'] ?? 0),
            'amount' => trim(self::toString($line['amount'] ?? '')),
            'suggestedGross' => self::toString($line['suggestedGross'] ?? ''),
            'suggestedNet' => self::toString($line['suggestedNet'] ?? ''),
            'suggestedTax' => self::toString($line['suggestedTax'] ?? ''),
            'remove' => (bool) ($line['remove'] ?? false),
        ];
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function isLine(array $line): bool
    {
        $type = RefundLineType::tryFrom(self::toString($line['type']));

        return $type !== null && ($type !== RefundLineType::Free || $line['amount'] !== '' || $line['title'] !== '');
    }

    /**
     * @param array<array-key, mixed> $line
     */
    private function createRefundLine(array $line, RefundableOrder $refundableOrder): RefundLine
    {
        $amount = self::parseAmount(self::toString($line['amount'] ?? ''));
        $suggestedAmount = self::toString($line[$this->amountMode === self::AMOUNT_MODE_NET ? 'suggestedNet' : 'suggestedGross'] ?? '');
        $taxClassUid = self::toInt($line['taxClassUid'] ?? 0);

        if ($suggestedAmount !== '' && abs($amount - self::parseAmount($suggestedAmount)) < 0.00001) {
            $gross = self::parseAmount(self::toString($line['suggestedGross'] ?? ''));
            $net = self::parseAmount(self::toString($line['suggestedNet'] ?? ''));
            $tax = self::parseAmount(self::toString($line['suggestedTax'] ?? ''));
        } else {
            $calc = $refundableOrder->taxClasses[$taxClassUid] ?? 0.0;
            if ($this->amountMode === self::AMOUNT_MODE_NET) {
                $net = round($amount, 2);
                $tax = round($net * $calc, 2);
                $gross = round($net + $tax, 2);
            } else {
                $gross = round($amount, 2);
                $tax = round($gross - $gross / (1 + $calc), 2);
                $net = round($gross - $tax, 2);
            }
        }

        return new RefundLine(
            type: RefundLineType::from(self::toString($line['type'] ?? '')),
            gross: $gross,
            net: $net,
            tax: $tax,
            taxClassUid: $taxClassUid,
            title: self::toString($line['title'] ?? ''),
            count: self::toInt($line['count'] ?? 0),
            orderProductUid: self::toInt($line['orderProductUid'] ?? 0),
            orderDiscountUid: self::toInt($line['orderDiscountUid'] ?? 0),
        );
    }

    private static function parseAmount(string $amount): float
    {
        $normalized = str_replace([' ', ','], ['', '.'], $amount);

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    private static function formatAmount(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    private static function parseDate(string $date): ?DateTimeImmutable
    {
        $parsedDate = $date === '' ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsedDate === false ? null : $parsedDate;
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
