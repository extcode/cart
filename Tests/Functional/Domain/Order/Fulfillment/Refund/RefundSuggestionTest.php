<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundSuggestion;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * See Tests/Functional/Domain/Order/Fulfillment/Fixtures/OrderForRefunds.php
 * for the amounts of the order.
 */
#[CoversClass(RefundSuggestion::class)]
final class RefundSuggestionTest extends FunctionalTestCase
{
    use TestingFramework;

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private RefundSuggestion $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderForRefunds.php');

        $subject = $this->get(RefundSuggestion::class);
        self::assertInstanceOf(RefundSuggestion::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function suggestForCountsSuggestsTheValueOfTheCountsAndTheirShareOfAPercentageCouponInTheirTaxClass(): void
    {
        self::assertEquals(
            [
                new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 2, 'Book', 1, orderProductUid: 11),
                new RefundLine(RefundLineType::Discount, -2.14, -2.00, -0.14, 2, 'Coupon 10 %', orderDiscountUid: 5),
            ],
            $this->subject->suggestForCounts(1, [11 => 1])
        );
    }

    #[Test]
    public function aCouponStoredWithNegativeAmountsIsRefundedAsNegativeLine(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_cart_domain_model_order_discount')->update(
            'tx_cart_domain_model_order_discount',
            ['gross' => -8.85, 'net' => -7.84, 'taxes' => '{"2":-0.28,"1":-0.73}'],
            ['uid' => 5]
        );

        self::assertEquals(
            [
                new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 2, 'Book', 1, orderProductUid: 11),
                new RefundLine(RefundLineType::Discount, -2.14, -2.00, -0.14, 2, 'Coupon 10 %', orderDiscountUid: 5),
            ],
            $this->subject->suggestForCounts(1, [11 => 1])
        );
    }

    #[Test]
    public function suggestForCountsSplitsTheCouponShareByTaxClass(): void
    {
        $lines = $this->subject->suggestForCounts(1, [11 => 2, 12 => 1]);

        self::assertEquals(
            [
                new RefundLine(RefundLineType::Discount, -4.28, -4.00, -0.28, 2, 'Coupon 10 %', orderDiscountUid: 5),
                new RefundLine(RefundLineType::Discount, -2.38, -2.00, -0.38, 1, 'Coupon 10 %', orderDiscountUid: 5),
            ],
            array_values(array_filter($lines, static fn (RefundLine $line): bool => $line->type === RefundLineType::Discount))
        );
    }

    #[Test]
    public function theRefundOfTheLastCountsGetsTheRemainder(): void
    {
        $this->addRefund([
            new RefundLine(RefundLineType::Product, 3.33, 2.80, 0.53, 1, 'Pen', 1, orderProductUid: 14),
            new RefundLine(RefundLineType::Discount, -0.33, -0.28, -0.05, 1, 'Coupon 10 %', orderDiscountUid: 5),
        ]);
        $this->addRefund([
            new RefundLine(RefundLineType::Product, 3.33, 2.80, 0.53, 1, 'Pen', 1, orderProductUid: 14),
            new RefundLine(RefundLineType::Discount, -0.33, -0.28, -0.05, 1, 'Coupon 10 %', orderDiscountUid: 5),
        ]);

        self::assertEquals(
            [new RefundLine(RefundLineType::Product, 3.34, 2.80, 0.54, 1, 'Pen', 1, orderProductUid: 14)],
            array_values(array_filter(
                $this->subject->suggestForCounts(1, [14 => 1]),
                static fn (RefundLine $line): bool => $line->type === RefundLineType::Product
            ))
        );
    }

    #[Test]
    public function theCouponShareOfTheLastCountsOfATaxClassIsTheRemainder(): void
    {
        $this->addRefund([
            new RefundLine(RefundLineType::Product, 23.80, 20.00, 3.80, 1, 'Mug', 1, orderProductUid: 12),
            new RefundLine(RefundLineType::Product, 11.90, 10.00, 1.90, 1, 'Download', 1, orderProductUid: 13),
            new RefundLine(RefundLineType::Discount, -3.57, -3.00, -0.57, 1, 'Coupon 10 %', orderDiscountUid: 5),
        ]);

        $discountLines = array_values(array_filter(
            $this->subject->suggestForCounts(1, [14 => 3]),
            static fn (RefundLine $line): bool => $line->type === RefundLineType::Discount
        ));

        self::assertEquals(
            [new RefundLine(RefundLineType::Discount, -1.00, -0.84, -0.16, 1, 'Coupon 10 %', orderDiscountUid: 5)],
            $discountLines,
            'The coupon of the tax class 19 % is 4.57 with tax 0.73, 3.57 with tax 0.57 are refunded already.'
        );
    }

    #[Test]
    public function aFixedCouponIsSharedByAllProductsInItsOwnTaxClass(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_cart_domain_model_order_discount')->update(
            'tx_cart_domain_model_order_discount',
            ['gross' => 5.00, 'net' => 4.20, 'tax' => 0.80, 'tax_class' => 1, 'coupon_type' => 'Extcode\\Cart\\Domain\\Model\\Cart\\CartCoupon', 'taxes' => '{"1":0.80}'],
            ['uid' => 5]
        );

        self::assertEquals(
            [
                new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 2, 'Book', 1, orderProductUid: 11),
                new RefundLine(RefundLineType::Discount, -1.21, -1.02, -0.19, 1, 'Coupon 10 %', orderDiscountUid: 5),
            ],
            $this->subject->suggestForCounts(1, [11 => 1])
        );
    }

    #[Test]
    public function alreadyRefundedCountsAreNotSuggestedAgain(): void
    {
        $this->addRefund([new RefundLine(RefundLineType::Product, 23.80, 20.00, 3.80, 1, 'Mug', 1, orderProductUid: 12)]);

        self::assertSame([], $this->subject->suggestForCounts(1, [12 => 1, 99 => 1]));
    }

    #[Test]
    public function aReversalSuggestsOnlyItsOwnCountsWhichAreNotRefundedYet(): void
    {
        $cancellation = $this->addReversal(ReversalType::Cancellation, CancellationStatus::ACCEPTED, [14 => 1]);
        $return = $this->addReversal(ReversalType::Return, ReturnStatus::ACCEPTED, [14 => 1]);
        $this->addRefund([new RefundLine(RefundLineType::Product, 3.33, 2.80, 0.53, 1, 'Pen', 1, orderProductUid: 14)], $cancellation->uid);

        self::assertSame(
            [],
            self::filterProductLines($this->subject->suggestForReversal($cancellation)),
            'The pen of the cancellation is refunded, the other pens belong to other reversals.'
        );
        self::assertEquals(
            [new RefundLine(RefundLineType::Product, 3.33, 2.80, 0.53, 1, 'Pen', 1, orderProductUid: 14)],
            self::filterProductLines($this->subject->suggestForReversal($return))
        );
    }

    #[Test]
    public function shippingAndPaymentAreSuggestedWhenEverythingShippableIsCanceledOrReturned(): void
    {
        $this->addReversal(ReversalType::Cancellation, CancellationStatus::ACCEPTED, [11 => 2, 12 => 1]);

        self::assertSame([], self::filterServiceLines($this->subject->suggestForCounts(1, [11 => 2, 12 => 1])));

        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::RECEIVED, [14 => 3]);

        self::assertEquals(
            [
                new RefundLine(RefundLineType::Shipping, 5.95, 5.00, 0.95, 1, 'Standard'),
                new RefundLine(RefundLineType::Payment, 1.19, 1.00, 0.19, 1, 'Invoice'),
            ],
            self::filterServiceLines($this->subject->suggestForReversal($reversal)),
            'The products of the return which is not accepted yet count as returned.'
        );
    }

    #[Test]
    public function theSuggestedShippingCostsAreLimitedByTheSiteSetting(): void
    {
        self::createSite(['extcode' => ['cart' => ['refund' => ['shippingAmount' => '4.95']]]]);
        $this->addReversal(ReversalType::Cancellation, CancellationStatus::ACCEPTED, [11 => 2, 12 => 1, 14 => 3]);

        self::assertEquals(
            [new RefundLine(RefundLineType::Shipping, 4.95, 4.16, 0.79, 1, 'Standard')],
            array_values(array_filter(
                $this->subject->suggestForCounts(1, [11 => 2]),
                static fn (RefundLine $line): bool => $line->type === RefundLineType::Shipping
            ))
        );
    }

    #[Test]
    public function alreadyRefundedShippingCostsAreNotSuggestedAgain(): void
    {
        $this->addReversal(ReversalType::Cancellation, CancellationStatus::ACCEPTED, [11 => 2, 12 => 1, 14 => 3]);
        $this->addRefund([new RefundLine(RefundLineType::Shipping, 5.95, 5.00, 0.95, 1, 'Standard')]);

        self::assertEquals(
            [new RefundLine(RefundLineType::Payment, 1.19, 1.00, 0.19, 1, 'Invoice')],
            self::filterServiceLines($this->subject->suggestForCounts(1, [11 => 2]))
        );
    }

    /**
     * @param list<RefundLine> $lines
     *
     * @return list<RefundLine>
     */
    private static function filterProductLines(array $lines): array
    {
        return array_values(array_filter($lines, static fn (RefundLine $line): bool => $line->type === RefundLineType::Product));
    }

    /**
     * @param list<RefundLine> $lines
     *
     * @return list<RefundLine>
     */
    private static function filterServiceLines(array $lines): array
    {
        return array_values(array_filter(
            $lines,
            static fn (RefundLine $line): bool => in_array($line->type, [RefundLineType::Shipping, RefundLineType::Payment], true)
        ));
    }

    /**
     * @param list<RefundLine> $lines
     */
    private function addRefund(array $lines, int $reversalUid = 0): void
    {
        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);
        $refundRepository->add(new Refund(orderItemUid: 1, status: RefundStatus::REFUNDED, lines: $lines, reversalUid: $reversalUid));
    }

    /**
     * @param array<int, int> $countsByOrderProductUid
     */
    private function addReversal(ReversalType $type, string $status, array $countsByOrderProductUid): Reversal
    {
        $reversalRepository = $this->get(ReversalRepository::class);
        self::assertInstanceOf(ReversalRepository::class, $reversalRepository);
        $products = [];
        foreach ($countsByOrderProductUid as $orderProductUid => $count) {
            $products[] = new ReversalProduct(orderProductUid: $orderProductUid, count: $count);
        }
        $reversal = $reversalRepository->findByUid($reversalRepository->add(new Reversal(1, $type, $status, $products)));
        self::assertInstanceOf(Reversal::class, $reversal);

        return $reversal;
    }

    /**
     * The site of the shop root page 101 with the storage page 105 of the orders.
     *
     * @param array<string, mixed> $settings
     */
    private static function createSite(array $settings): void
    {
        $siteWriter = GeneralUtility::makeInstance(SiteWriter::class);
        $siteWriter->createNewBasicSite('main', 101, 'https://example.com/', ['extcode/cart-fulfillment']);
        $siteWriter->writeSettings('main', $settings);
        // reads the sites without cache, as the site of the previous test is cached
        GeneralUtility::makeInstance(SiteFinder::class)->getAllSites(false);
    }
}
