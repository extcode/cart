<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(RefundRepository::class)]
#[CoversClass(Refund::class)]
final class RefundRepositoryTest extends FunctionalTestCase
{
    use TestingFramework;

    private const CURRENT_DATE = '2026-12-05 10:30:00';

    private const REFUND_TABLE_NAME = 'tx_cart_domain_model_order_refund';

    private const REFUND_LINE_TABLE_NAME = 'tx_cart_domain_model_order_refund_line';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private RefundRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_item' => [
                ['uid' => 1, 'pid' => 105, 'order_number' => 'O-1', 'products' => 2],
                ['uid' => 2, 'pid' => 105, 'order_number' => 'O-2', 'products' => 1],
            ],
        ]);

        $context = GeneralUtility::makeInstance(Context::class);
        $context->setAspect('date', new DateTimeAspect(new DateTimeImmutable(self::CURRENT_DATE)));

        $this->subject = new RefundRepository($this->getConnectionPool(), $context);
    }

    #[Test]
    public function addStoresTheRefundWithItsLinesAndTheSumsOfTheLinesOnThePageOfTheOrder(): void
    {
        $refundUid = $this->subject->add(self::createRefundOfAReturnedBookWithItsCouponShare());

        $currentTimestamp = (new DateTimeImmutable(self::CURRENT_DATE))->getTimestamp();
        self::assertEquals(
            [
                [
                    'uid' => $refundUid,
                    'pid' => 105,
                    'tstamp' => $currentTimestamp,
                    'crdate' => $currentTimestamp,
                    'item' => 1,
                    'reversal' => 7,
                    'status' => RefundStatus::REFUNDED,
                    'gross' => 19.5,
                    'net' => 18.22,
                    'transaction_id' => 'PAYID-123',
                    'credit_note_number' => 'CN-1',
                    'credit_note_date' => (new DateTimeImmutable('2026-12-04'))->getTimestamp(),
                    'note' => 'returned book',
                    'refund_lines' => 3,
                ],
            ],
            self::castAmounts($this->fetchRows(
                self::REFUND_TABLE_NAME,
                ['uid', 'pid', 'tstamp', 'crdate', 'item', 'reversal', 'status', 'gross', 'net', 'transaction_id', 'credit_note_number', 'credit_note_date', 'note', 'refund_lines']
            ))
        );
        self::assertEquals(
            [
                ['pid' => 105, 'refund' => $refundUid, 'type' => 'product', 'order_product' => 11, 'order_discount' => 0, 'count' => 1, 'title' => 'Book', 'gross' => 21.4, 'net' => 20.0, 'tax' => 1.4, 'tax_class' => 2],
                ['pid' => 105, 'refund' => $refundUid, 'type' => 'discount', 'order_product' => 0, 'order_discount' => 5, 'count' => 0, 'title' => 'Coupon', 'gross' => -2.14, 'net' => -2.0, 'tax' => -0.14, 'tax_class' => 2],
                ['pid' => 105, 'refund' => $refundUid, 'type' => 'free', 'order_product' => 0, 'order_discount' => 0, 'count' => 0, 'title' => 'Goodwill', 'gross' => 0.24, 'net' => 0.22, 'tax' => 0.02, 'tax_class' => 1],
            ],
            self::castAmounts($this->fetchRows(
                self::REFUND_LINE_TABLE_NAME,
                ['pid', 'refund', 'type', 'order_product', 'order_discount', 'count', 'title', 'gross', 'net', 'tax', 'tax_class']
            ))
        );
    }

    #[Test]
    public function addCountsTheRefundsOfTheOrderItem(): void
    {
        $this->subject->add(new Refund(orderItemUid: 1, status: RefundStatus::PENDING));
        $this->subject->add(new Refund(orderItemUid: 1, status: RefundStatus::REFUNDED));

        self::assertSame(
            [
                ['uid' => 1, 'refunds' => 2],
                ['uid' => 2, 'refunds' => 0],
            ],
            $this->fetchRows('tx_cart_domain_model_order_item', ['uid', 'refunds'])
        );
    }

    #[Test]
    public function addThrowsAnExceptionForAnUnknownOrderItem(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The order item 3 does not exist.', 1796500001));

        $this->subject->add(new Refund(orderItemUid: 3, status: RefundStatus::PENDING));
    }

    #[Test]
    public function findByUidReturnsTheStoredRefundWithItsLines(): void
    {
        $refund = self::createRefundOfAReturnedBookWithItsCouponShare();
        $refundUid = $this->subject->add($refund);

        $foundRefund = $this->subject->findByUid($refundUid);

        self::assertInstanceOf(Refund::class, $foundRefund);
        self::assertSame($refundUid, $foundRefund->uid);
        self::assertSame(1, $foundRefund->orderItemUid);
        self::assertSame(7, $foundRefund->reversalUid);
        self::assertSame(RefundStatus::REFUNDED, $foundRefund->status);
        self::assertSame('PAYID-123', $foundRefund->transactionId);
        self::assertSame('CN-1', $foundRefund->creditNoteNumber);
        self::assertSame((new DateTimeImmutable('2026-12-04'))->getTimestamp(), $foundRefund->creditNoteDate?->getTimestamp());
        self::assertSame('returned book', $foundRefund->note);
        self::assertSame(19.5, $foundRefund->getGross());
        self::assertSame(18.22, $foundRefund->getNet());
        self::assertCount(3, $foundRefund->lines);
        self::assertEquals(
            new RefundLine(
                type: RefundLineType::Discount,
                gross: -2.14,
                net: -2.0,
                tax: -0.14,
                taxClassUid: 2,
                title: 'Coupon',
                orderDiscountUid: 5,
                uid: $foundRefund->lines[1]->uid,
            ),
            $foundRefund->lines[1]
        );
    }

    #[Test]
    public function findByUidReturnsARefundWithoutCreditNoteAndLines(): void
    {
        $refundUid = $this->subject->add(new Refund(orderItemUid: 1, status: RefundStatus::PENDING));

        $foundRefund = $this->subject->findByUid($refundUid);

        self::assertInstanceOf(Refund::class, $foundRefund);
        self::assertSame(0, $foundRefund->reversalUid);
        self::assertNull($foundRefund->creditNoteDate);
        self::assertSame([], $foundRefund->lines);
        self::assertSame(0.0, $foundRefund->getGross());
    }

    #[Test]
    public function findByUidReturnsNullForAnUnknownOrDeletedRefund(): void
    {
        $refundUid = $this->subject->add(new Refund(orderItemUid: 1, status: RefundStatus::PENDING));
        $this->getConnectionPool()
            ->getConnectionForTable(self::REFUND_TABLE_NAME)
            ->update(self::REFUND_TABLE_NAME, ['deleted' => 1], ['uid' => $refundUid])
        ;

        self::assertNull($this->subject->findByUid($refundUid));
        self::assertNull($this->subject->findByUid($refundUid + 1));
    }

    #[Test]
    public function findByOrderItemReturnsTheRefundsOfTheOrderInTheOrderTheyWereCreated(): void
    {
        $firstRefundUid = $this->subject->add(new Refund(orderItemUid: 1, status: RefundStatus::REFUNDED));
        $this->subject->add(new Refund(orderItemUid: 2, status: RefundStatus::REFUNDED));
        $secondRefundUid = $this->subject->add(self::createRefundOfAReturnedBookWithItsCouponShare());

        $refunds = $this->subject->findByOrderItem(1);

        self::assertSame([$firstRefundUid, $secondRefundUid], array_map(static fn (Refund $refund): int => $refund->uid, $refunds));
        self::assertSame([0, 3], array_map(static fn (Refund $refund): int => count($refund->lines), $refunds));
    }

    #[Test]
    public function findByOrderItemReturnsAnEmptyListForAnOrderWithoutRefunds(): void
    {
        self::assertSame([], $this->subject->findByOrderItem(1));
    }

    #[Test]
    public function changeStatusIfExpectedChangesOnlyARefundWithTheExpectedStatus(): void
    {
        $refundUid = $this->subject->add(new Refund(orderItemUid: 1, status: RefundStatus::PENDING));

        self::assertFalse($this->subject->changeStatusIfExpected($refundUid, RefundStatus::FAILED, RefundStatus::REFUNDED, new DateTimeImmutable()));
        self::assertSame(RefundStatus::PENDING, $this->subject->findStatusByRefundUid($refundUid));

        self::assertTrue($this->subject->changeStatusIfExpected($refundUid, RefundStatus::PENDING, RefundStatus::REFUNDED, new DateTimeImmutable()));
        self::assertSame(RefundStatus::REFUNDED, $this->subject->findStatusByRefundUid($refundUid));
    }

    #[Test]
    public function findStatusByRefundUidReturnsNullForAnUnknownRefund(): void
    {
        self::assertNull($this->subject->findStatusByRefundUid(1));
    }

    private static function createRefundOfAReturnedBookWithItsCouponShare(): Refund
    {
        return new Refund(
            orderItemUid: 1,
            status: RefundStatus::REFUNDED,
            lines: [
                new RefundLine(RefundLineType::Product, 21.4, 20.0, 1.4, 2, 'Book', 1, orderProductUid: 11),
                new RefundLine(RefundLineType::Discount, -2.14, -2.0, -0.14, 2, 'Coupon', orderDiscountUid: 5),
                new RefundLine(RefundLineType::Free, 0.24, 0.22, 0.02, 1, 'Goodwill'),
            ],
            reversalUid: 7,
            transactionId: 'PAYID-123',
            creditNoteNumber: 'CN-1',
            creditNoteDate: new DateTimeImmutable('2026-12-04'),
            note: 'returned book',
        );
    }

    /**
     * The database returns decimals as strings, e.g. "19.50000".
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function castAmounts(array $rows): array
    {
        return array_map(
            static function (array $row): array {
                foreach (['gross', 'net', 'tax'] as $field) {
                    if (array_key_exists($field, $row) && is_numeric($row[$field])) {
                        $row[$field] = (float) $row[$field];
                    }
                }

                return $row;
            },
            $rows
        );
    }

    /**
     * @param list<string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private function fetchRows(string $table, array $fields): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select(...$fields)
            ->from($table)
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative()
        ;
    }
}
