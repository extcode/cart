<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantities;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantity;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;

/**
 * Suggests the lines of a refund: the value of the refunded counts, their
 * share of the coupons and, when everything shippable came back, the costs
 * of shipping and payment. The editor changes the lines before the refund is
 * created.
 *
 * The refund which takes the last counts gets the remainder instead of the
 * rounded share, so the refunds of an order add up to its amounts exactly.
 *
 * @internal
 */
final readonly class RefundSuggestion
{
    public function __construct(
        private RefundableOrderLoader $refundableOrderLoader,
        private OrderProductQuantityCalculator $orderProductQuantityCalculator,
        private RefundSettings $refundSettings,
    ) {
    }

    /**
     * @return list<RefundLine>
     */
    public function suggestForReversal(Reversal $reversal): array
    {
        $order = $this->refundableOrderLoader->load($reversal->orderItemUid);
        $refundedCountsByOrderProductUid = self::sumRefundedCountsOfReversal($order, $reversal->uid);

        $countsByOrderProductUid = [];
        foreach ($reversal->products as $reversalProduct) {
            $countsByOrderProductUid[$reversalProduct->orderProductUid]
                = ($countsByOrderProductUid[$reversalProduct->orderProductUid] ?? 0) + $reversalProduct->count;
        }
        // counts of the reversal which were refunded already, the other counts of the product belong to other reversals
        foreach ($countsByOrderProductUid as $orderProductUid => $count) {
            $countsByOrderProductUid[$orderProductUid] = $count - ($refundedCountsByOrderProductUid[$orderProductUid] ?? 0);
        }

        // the refund is often prepared before the reversal is accepted
        $pendingCountsByOrderProductUid = $reversal->isFinal() ? [] : $countsByOrderProductUid;

        return $this->suggest($order, $countsByOrderProductUid, $pendingCountsByOrderProductUid);
    }

    /**
     * @param array<int, int> $countsByOrderProductUid
     *
     * @return list<RefundLine>
     */
    public function suggestForCounts(int $orderItemUid, array $countsByOrderProductUid): array
    {
        return $this->suggest($this->refundableOrderLoader->load($orderItemUid), $countsByOrderProductUid, []);
    }

    /**
     * @return array<int, int> by uid of the ordered product
     */
    private static function sumRefundedCountsOfReversal(RefundableOrder $order, int $reversalUid): array
    {
        $refundedCountsByOrderProductUid = [];
        foreach ($order->refunds as $refund) {
            if ($refund->reversalUid !== $reversalUid) {
                continue;
            }
            foreach ($refund->lines as $line) {
                if ($line->type === RefundLineType::Product) {
                    $refundedCountsByOrderProductUid[$line->orderProductUid]
                        = ($refundedCountsByOrderProductUid[$line->orderProductUid] ?? 0) + $line->count;
                }
            }
        }

        return $refundedCountsByOrderProductUid;
    }

    /**
     * @param array<int, int> $countsByOrderProductUid
     * @param array<int, int> $pendingCountsByOrderProductUid counts which will be canceled or returned
     *
     * @return list<RefundLine>
     */
    private function suggest(RefundableOrder $order, array $countsByOrderProductUid, array $pendingCountsByOrderProductUid): array
    {
        $orderItemUid = $order->orderItemUid;

        $productLines = [];
        $refundedCountsByOrderProductUid = [];
        $valuesByOrderProductUid = [];
        foreach ($countsByOrderProductUid as $orderProductUid => $count) {
            $product = $order->products[$orderProductUid] ?? null;
            if ($product === null) {
                continue;
            }
            // already refunded counts are not suggested again
            $count = min($count, $product->count - $order->getRefundedCount($orderProductUid));
            if ($count <= 0) {
                continue;
            }
            $productLines[] = self::createProductLine($order, $product, $count);
            $refundedCountsByOrderProductUid[$orderProductUid] = $count;
            $valuesByOrderProductUid[$orderProductUid] = $product->gross * $count / $product->count;
        }

        $lines = [...$productLines, ...self::createDiscountLines($order, $refundedCountsByOrderProductUid, $valuesByOrderProductUid)];

        $orderProductQuantities = $this->orderProductQuantityCalculator->calculateForOrderItem($orderItemUid);
        if (self::isEverythingBack($orderProductQuantities, $pendingCountsByOrderProductUid)) {
            $lines = [...$lines, ...$this->createServiceLines($order)];
        }

        return $lines;
    }

    private static function createProductLine(RefundableOrder $order, RefundableProduct $product, int $count): RefundLine
    {
        $isLastCount = $order->getRefundedCount($product->uid) + $count >= $product->count;
        if ($isLastCount) {
            $refunded = $order->getRefundedProductAmounts($product->uid);
            $gross = round($product->gross - $refunded['gross'], 2);
            $tax = round($product->tax - $refunded['tax'], 2);
        } else {
            $gross = round($product->gross * $count / $product->count, 2);
            $tax = round($product->tax * $count / $product->count, 2);
        }

        return new RefundLine(
            type: RefundLineType::Product,
            gross: $gross,
            net: round($gross - $tax, 2),
            tax: $tax,
            taxClassUid: $product->taxClassUid,
            title: $product->title,
            count: $count,
            orderProductUid: $product->uid,
        );
    }

    /**
     * @param array<int, int> $countsByOrderProductUid
     * @param array<int, float> $valuesByOrderProductUid the unrounded value of the refunded counts
     *
     * @return list<RefundLine>
     */
    private static function createDiscountLines(RefundableOrder $order, array $countsByOrderProductUid, array $valuesByOrderProductUid): array
    {
        $productGross = $order->getProductGross();
        if ($valuesByOrderProductUid === [] || $productGross <= 0.0) {
            return [];
        }

        $lines = [];
        foreach ($order->discounts as $discount) {
            if ($discount->isPercentage) {
                foreach (self::groupByTaxClass($order->products) as $taxClassUid => $products) {
                    $classGross = array_sum(array_map(static fn (RefundableProduct $product): float => $product->gross, $products));
                    $classValue = array_sum(array_map(static fn (RefundableProduct $product): float => $valuesByOrderProductUid[$product->uid] ?? 0.0, $products));
                    if ($classGross <= 0.0 || $classValue <= 0.0) {
                        continue;
                    }
                    $discountGross = $discount->gross * $classGross / $productGross;
                    $lines[] = self::createDiscountLine(
                        $order,
                        $discount,
                        $taxClassUid,
                        $discountGross,
                        $discount->taxes[$taxClassUid] ?? self::taxOfGross($discountGross, $order->taxClasses[$taxClassUid] ?? 0.0),
                        $classValue / $classGross,
                        self::areRefundedCompletely($order, $products, $countsByOrderProductUid)
                    );
                }
                continue;
            }

            $lines[] = self::createDiscountLine(
                $order,
                $discount,
                $discount->taxClassUid,
                $discount->gross,
                $discount->taxes[$discount->taxClassUid] ?? $discount->tax,
                array_sum($valuesByOrderProductUid) / $productGross,
                self::areRefundedCompletely($order, $order->products, $countsByOrderProductUid)
            );
        }

        return array_values(array_filter($lines, static fn (RefundLine $line): bool => abs($line->gross) >= 0.005));
    }

    private static function createDiscountLine(
        RefundableOrder $order,
        RefundableDiscount $discount,
        int $taxClassUid,
        float $discountGross,
        float $discountTax,
        float $share,
        bool $isLastShare
    ): RefundLine {
        if ($isLastShare) {
            $refunded = $order->getRefundedDiscountAmounts($discount->uid, $taxClassUid);
            $gross = round($discountGross + $refunded['gross'], 2);
            $tax = round($discountTax + $refunded['tax'], 2);
        } else {
            $gross = round($discountGross * $share, 2);
            $tax = round($discountTax * $share, 2);
        }

        return new RefundLine(
            type: RefundLineType::Discount,
            gross: -$gross,
            net: -round($gross - $tax, 2),
            tax: -$tax,
            taxClassUid: $taxClassUid,
            title: $discount->title,
            orderDiscountUid: $discount->uid,
        );
    }

    /**
     * @return list<RefundLine>
     */
    private function createServiceLines(RefundableOrder $order): array
    {
        $lines = [];
        if ($order->shipping !== null) {
            $shippingAmount = $this->refundSettings->getShippingAmount($order->pid);
            $lines[] = self::createServiceLine(
                RefundLineType::Shipping,
                $order->shipping,
                $order,
                $shippingAmount === null ? $order->shipping->gross : min($shippingAmount, $order->shipping->gross)
            );
        }
        if ($order->payment !== null) {
            $lines[] = self::createServiceLine(RefundLineType::Payment, $order->payment, $order, $order->payment->gross);
        }

        return array_values(array_filter($lines, static fn (?RefundLine $line): bool => $line !== null));
    }

    private static function createServiceLine(RefundLineType $type, RefundableService $service, RefundableOrder $order, float $suggestedGross): ?RefundLine
    {
        $gross = round($suggestedGross - $order->getRefundedServiceAmounts($type)['gross'], 2);
        if ($gross < 0.005 || $service->gross <= 0.0) {
            return null;
        }
        $tax = round($service->tax * $gross / $service->gross, 2);

        return new RefundLine(
            type: $type,
            gross: $gross,
            net: round($gross - $tax, 2),
            tax: $tax,
            taxClassUid: $service->taxClassUid,
            title: $service->title,
        );
    }

    /**
     * The shippable products, or all products of an order without shippable
     * products, are canceled or returned completely.
     *
     * @param array<int, int> $pendingCountsByOrderProductUid
     */
    private static function isEverythingBack(OrderProductQuantities $orderProductQuantities, array $pendingCountsByOrderProductUid): bool
    {
        $quantities = array_filter(
            iterator_to_array($orderProductQuantities),
            static fn (OrderProductQuantity $quantity): bool => $quantity->orderedCount > 0
                && ($quantity->isShippable || !$orderProductQuantities->hasShippableProducts())
        );
        foreach ($quantities as $quantity) {
            $backCount = $quantity->canceledCount + $quantity->returnedCount + ($pendingCountsByOrderProductUid[$quantity->orderProductUid] ?? 0);
            if ($backCount < $quantity->orderedCount) {
                return false;
            }
        }

        return $quantities !== [];
    }

    /**
     * @param array<int, RefundableProduct> $products
     * @param array<int, int> $countsByOrderProductUid
     */
    private static function areRefundedCompletely(RefundableOrder $order, array $products, array $countsByOrderProductUid): bool
    {
        foreach ($products as $product) {
            if ($order->getRefundedCount($product->uid) + ($countsByOrderProductUid[$product->uid] ?? 0) < $product->count) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, RefundableProduct> $products
     *
     * @return array<int, array<int, RefundableProduct>> by uid of the tax class
     */
    private static function groupByTaxClass(array $products): array
    {
        $productsByTaxClassUid = [];
        foreach ($products as $product) {
            $productsByTaxClassUid[$product->taxClassUid][$product->uid] = $product;
        }

        return $productsByTaxClassUid;
    }

    private static function taxOfGross(float $gross, float $calc): float
    {
        return $calc > 0.0 ? $gross - $gross / (1 + $calc) : 0.0;
    }
}
