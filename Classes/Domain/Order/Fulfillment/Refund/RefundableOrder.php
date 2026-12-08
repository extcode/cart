<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Status\PaymentStatus;

/**
 * The amounts of an order and its refunds which did not fail, read for the
 * checks and the suggestions of a refund.
 *
 * @internal
 */
final readonly class RefundableOrder
{
    private const PAID_STATUSES = [
        PaymentStatus::PAID,
        PaymentStatus::PARTIALLY_REFUNDED,
        PaymentStatus::REFUNDED,
    ];

    public function __construct(
        public int $orderItemUid,
        public int $pid,
        public string $paymentStatus,
        public float $totalGross,
        /**
         * @var array<int, RefundableProduct> by uid
         */
        public array $products,
        /**
         * @var list<RefundableDiscount>
         */
        public array $discounts,
        public ?RefundableService $shipping,
        public ?RefundableService $payment,
        /**
         * @var array<int, float> uid of the tax class of the order => calc, e.g. 0.19
         */
        public array $taxClasses,
        /**
         * @var list<Refund>
         */
        public array $refunds,
        /**
         * @var array<int, string> uid of the tax class of the order => title
         */
        public array $taxClassTitles = [],
    ) {
    }

    public function isPaid(): bool
    {
        return in_array($this->paymentStatus, self::PAID_STATUSES, true);
    }

    /**
     * The total gross of a paid order; cart knows no partial payments.
     */
    public function getPaidAmount(): float
    {
        return $this->totalGross;
    }

    public function getProductGross(): float
    {
        return array_sum(array_map(static fn (RefundableProduct $product): float => $product->gross, $this->products));
    }

    public function getRefundedCount(int $orderProductUid): int
    {
        return array_sum(array_map(
            static fn (RefundLine $line): int => $line->count,
            $this->findLines(RefundLineType::Product, static fn (RefundLine $line): bool => $line->orderProductUid === $orderProductUid)
        ));
    }

    /**
     * @return array{gross: float, net: float, tax: float}
     */
    public function getRefundedProductAmounts(int $orderProductUid): array
    {
        return self::sumAmounts($this->findLines(
            RefundLineType::Product,
            static fn (RefundLine $line): bool => $line->orderProductUid === $orderProductUid
        ));
    }

    /**
     * @return array{gross: float, net: float, tax: float} negative like the discount lines
     */
    public function getRefundedDiscountAmounts(int $orderDiscountUid, int $taxClassUid): array
    {
        return self::sumAmounts($this->findLines(
            RefundLineType::Discount,
            static fn (RefundLine $line): bool => $line->orderDiscountUid === $orderDiscountUid && $line->taxClassUid === $taxClassUid
        ));
    }

    /**
     * @return array{gross: float, net: float, tax: float}
     */
    public function getRefundedServiceAmounts(RefundLineType $type): array
    {
        return self::sumAmounts($this->findLines($type, static fn (): bool => true));
    }

    /**
     * The sum of the refunds which did not fail.
     */
    public function getRefundedGross(): float
    {
        return round(array_sum(array_map(static fn (Refund $refund): float => $refund->getGross(), $this->refunds)), 5);
    }

    /**
     * @param callable(RefundLine): bool $filter
     *
     * @return list<RefundLine>
     */
    private function findLines(RefundLineType $type, callable $filter): array
    {
        $lines = [];
        foreach ($this->refunds as $refund) {
            foreach ($refund->lines as $line) {
                if ($line->type === $type && $filter($line)) {
                    $lines[] = $line;
                }
            }
        }

        return $lines;
    }

    /**
     * @param list<RefundLine> $lines
     *
     * @return array{gross: float, net: float, tax: float}
     */
    private static function sumAmounts(array $lines): array
    {
        $amounts = ['gross' => 0.0, 'net' => 0.0, 'tax' => 0.0];
        foreach ($lines as $line) {
            $amounts['gross'] += $line->gross;
            $amounts['net'] += $line->net;
            $amounts['tax'] += $line->tax;
        }

        return array_map(static fn (float $amount): float => round($amount, 5), $amounts);
    }
}
