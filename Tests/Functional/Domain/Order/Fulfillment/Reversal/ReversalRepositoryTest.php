<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ReversalRepository::class)]
final class ReversalRepositoryTest extends FunctionalTestCase
{
    use TestingFramework;

    private const CURRENT_DATE = '2026-12-04 10:30:00';

    private const REVERSAL_TABLE_NAME = 'tx_cart_domain_model_order_reversal';

    private const REVERSAL_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_reversal_product';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private ReversalRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_item' => [
                ['uid' => 1, 'pid' => 105, 'order_number' => 'O-1', 'products' => 2],
                ['uid' => 2, 'pid' => 105, 'order_number' => 'O-2', 'products' => 1],
            ],
            'tx_cart_domain_model_order_product' => [
                ['uid' => 11, 'pid' => 105, 'item' => 1, 'sku' => 'book', 'count' => 3],
                ['uid' => 12, 'pid' => 105, 'item' => 1, 'sku' => 'mug', 'count' => 1],
                ['uid' => 21, 'pid' => 105, 'item' => 2, 'sku' => 'book', 'count' => 1],
            ],
        ]);

        $context = GeneralUtility::makeInstance(Context::class);
        $context->setAspect('date', new DateTimeAspect(new DateTimeImmutable(self::CURRENT_DATE)));

        $this->subject = new ReversalRepository($this->getConnectionPool(), $context);
    }

    #[Test]
    public function addStoresTheReturnWithItsProductsOnThePageOfTheOrder(): void
    {
        $reversalUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::RECEIVED,
            products: [
                new ReversalProduct(orderProductUid: 11, count: 2, isRestocked: true, condition: ItemCondition::New),
                new ReversalProduct(orderProductUid: 12, count: 1, condition: ItemCondition::Damaged),
            ],
            reason: 'wrong size',
            returnNumber: 'R-1',
            receivedDate: new DateTimeImmutable('2026-12-03 15:00:00'),
            overrideReason: 'goodwill',
            note: 'parcel opened',
        ));

        $currentTimestamp = (new DateTimeImmutable(self::CURRENT_DATE))->getTimestamp();
        self::assertSame(
            [
                [
                    'uid' => $reversalUid,
                    'pid' => 105,
                    'tstamp' => $currentTimestamp,
                    'crdate' => $currentTimestamp,
                    'item' => 1,
                    'type' => 'return',
                    'status' => ReturnStatus::RECEIVED,
                    'reason' => 'wrong size',
                    'return_number' => 'R-1',
                    'received_date' => (new DateTimeImmutable('2026-12-03 15:00:00'))->getTimestamp(),
                    'override_reason' => 'goodwill',
                    'note' => 'parcel opened',
                    'products' => 2,
                ],
            ],
            $this->fetchRows(
                self::REVERSAL_TABLE_NAME,
                ['uid', 'pid', 'tstamp', 'crdate', 'item', 'type', 'status', 'reason', 'return_number', 'received_date', 'override_reason', 'note', 'products']
            )
        );
        self::assertSame(
            [
                ['pid' => 105, 'reversal' => $reversalUid, 'order_product' => 11, 'count' => 2, 'restock' => 1, 'item_condition' => 'new'],
                ['pid' => 105, 'reversal' => $reversalUid, 'order_product' => 12, 'count' => 1, 'restock' => 0, 'item_condition' => 'damaged'],
            ],
            $this->fetchRows(self::REVERSAL_PRODUCT_TABLE_NAME, ['pid', 'reversal', 'order_product', 'count', 'restock', 'item_condition'])
        );
    }

    #[Test]
    public function addStoresAnEmptyConditionForACancellation(): void
    {
        $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 1)],
        ));

        self::assertSame(
            [['type' => 'cancellation', 'status' => CancellationStatus::ACCEPTED, 'received_date' => 0]],
            $this->fetchRows(self::REVERSAL_TABLE_NAME, ['type', 'status', 'received_date'])
        );
        self::assertSame(
            [['restock' => 0, 'item_condition' => '']],
            $this->fetchRows(self::REVERSAL_PRODUCT_TABLE_NAME, ['restock', 'item_condition'])
        );
    }

    #[Test]
    public function addCountsTheCancellationsAndReturnsOfTheOrderItem(): void
    {
        $this->subject->add(new Reversal(orderItemUid: 1, type: ReversalType::Cancellation, status: CancellationStatus::ACCEPTED));
        $this->subject->add(new Reversal(orderItemUid: 1, type: ReversalType::Return, status: ReturnStatus::REQUESTED));

        self::assertSame(
            [
                ['uid' => 1, 'reversals' => 2],
                ['uid' => 2, 'reversals' => 0],
            ],
            $this->fetchRows('tx_cart_domain_model_order_item', ['uid', 'reversals'])
        );
    }

    #[Test]
    public function addThrowsAnExceptionForAnUnknownOrderItem(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The order item 3 does not exist.', 1796386149));

        $this->subject->add(new Reversal(orderItemUid: 3, type: ReversalType::Return, status: ReturnStatus::REQUESTED));
    }

    #[Test]
    public function findByUidReturnsTheStoredReturnWithItsProducts(): void
    {
        $reversalUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::ACCEPTED,
            products: [
                new ReversalProduct(orderProductUid: 11, count: 1, isRestocked: true, condition: ItemCondition::Used),
            ],
            reason: 'does not fit',
            returnNumber: 'R-2',
            receivedDate: new DateTimeImmutable('2026-12-03 15:00:00'),
            overrideReason: 'goodwill',
            note: 'customer called',
        ));

        $foundReversal = $this->subject->findByUid($reversalUid);

        self::assertInstanceOf(Reversal::class, $foundReversal);
        self::assertSame($reversalUid, $foundReversal->uid);
        self::assertSame(1, $foundReversal->orderItemUid);
        self::assertSame(ReversalType::Return, $foundReversal->type);
        self::assertSame(ReturnStatus::ACCEPTED, $foundReversal->status);
        self::assertSame('does not fit', $foundReversal->reason);
        self::assertSame('R-2', $foundReversal->returnNumber);
        self::assertSame((new DateTimeImmutable('2026-12-03 15:00:00'))->getTimestamp(), $foundReversal->receivedDate?->getTimestamp());
        self::assertSame('goodwill', $foundReversal->overrideReason);
        self::assertSame('customer called', $foundReversal->note);
        self::assertCount(1, $foundReversal->products);
        self::assertSame(11, $foundReversal->products[0]->orderProductUid);
        self::assertSame(1, $foundReversal->products[0]->count);
        self::assertTrue($foundReversal->products[0]->isRestocked);
        self::assertSame(ItemCondition::Used, $foundReversal->products[0]->condition);
        self::assertGreaterThan(0, $foundReversal->products[0]->uid);
    }

    #[Test]
    public function findByUidReturnsACancellationWithoutReceivedDateAndCondition(): void
    {
        $reversalUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
        ));

        $foundReversal = $this->subject->findByUid($reversalUid);

        self::assertInstanceOf(Reversal::class, $foundReversal);
        self::assertSame(ReversalType::Cancellation, $foundReversal->type);
        self::assertNull($foundReversal->receivedDate);
        self::assertFalse($foundReversal->products[0]->isRestocked);
        self::assertNull($foundReversal->products[0]->condition);
    }

    #[Test]
    public function findByUidReturnsNullForAnUnknownOrDeletedReturn(): void
    {
        $reversalUid = $this->subject->add(new Reversal(orderItemUid: 1, type: ReversalType::Return, status: ReturnStatus::REQUESTED));
        $this->getConnectionPool()
            ->getConnectionForTable(self::REVERSAL_TABLE_NAME)
            ->update(self::REVERSAL_TABLE_NAME, ['deleted' => 1], ['uid' => $reversalUid])
        ;

        self::assertNull($this->subject->findByUid($reversalUid));
        self::assertNull($this->subject->findByUid($reversalUid + 1));
    }

    #[Test]
    public function changeProductsChangesTheRestockFlagAndTheConditionOfTheGivenProductsOfTheReturn(): void
    {
        $reversalUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::RECEIVED,
            products: [
                new ReversalProduct(orderProductUid: 11, count: 2),
                new ReversalProduct(orderProductUid: 12, count: 1, condition: ItemCondition::Used),
            ],
        ));
        $otherReversalUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::RECEIVED,
            products: [new ReversalProduct(orderProductUid: 11, count: 1)],
        ));
        $reversalProducts = $this->subject->findByUid($reversalUid)->products ?? [];
        $otherReversalProduct = ($this->subject->findByUid($otherReversalUid)->products ?? [])[0];

        $this->subject->changeProducts(
            $reversalUid,
            [
                new ReversalProduct(11, 99, isRestocked: true, condition: ItemCondition::Damaged, uid: $reversalProducts[0]->uid),
                new ReversalProduct(11, 1, isRestocked: true, condition: ItemCondition::Damaged, uid: $otherReversalProduct->uid),
            ],
            new DateTimeImmutable('2026-12-05 09:00:00')
        );

        self::assertSame(
            [
                ['count' => 2, 'restock' => 1, 'item_condition' => 'damaged', 'tstamp' => (new DateTimeImmutable('2026-12-05 09:00:00'))->getTimestamp()],
                ['count' => 1, 'restock' => 0, 'item_condition' => 'used', 'tstamp' => (new DateTimeImmutable(self::CURRENT_DATE))->getTimestamp()],
                ['count' => 1, 'restock' => 0, 'item_condition' => '', 'tstamp' => (new DateTimeImmutable(self::CURRENT_DATE))->getTimestamp()],
            ],
            $this->fetchRows(self::REVERSAL_PRODUCT_TABLE_NAME, ['count', 'restock', 'item_condition', 'tstamp']),
            'The counts, the other products and the products of other returns are kept.'
        );
    }

    #[Test]
    public function findStatusForUpdateReturnsTheStatusWithinATransaction(): void
    {
        $reversalUid = $this->subject->add(new Reversal(orderItemUid: 1, type: ReversalType::Return, status: ReturnStatus::RECEIVED));

        $status = $this->getConnectionPool()->getConnectionForTable(self::REVERSAL_TABLE_NAME)->transactional(
            fn (): ?string => $this->subject->findStatusForUpdate($reversalUid)
        );

        self::assertSame(ReturnStatus::RECEIVED, $status);
    }

    #[Test]
    public function findStatusForUpdateThrowsAnExceptionOutsideOfATransaction(): void
    {
        $this->expectExceptionObject(new LogicException('The cancellation or return can only be locked within a transaction.', 1796400020));

        $this->subject->findStatusForUpdate(1);
    }

    #[Test]
    public function findByOrderItemReturnsTheCancellationsAndReturnsOfTheOrderInTheOrderTheyWereCreated(): void
    {
        $cancellationUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
        ));
        $this->subject->add(new Reversal(
            orderItemUid: 2,
            type: ReversalType::Return,
            status: ReturnStatus::REQUESTED,
            products: [new ReversalProduct(orderProductUid: 21, count: 1)],
        ));
        $returnUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::REQUESTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 2)],
        ));

        $reversals = $this->subject->findByOrderItem(1);

        self::assertSame(
            [[$cancellationUid, ReversalType::Cancellation, [12 => 1]], [$returnUid, ReversalType::Return, [11 => 2]]],
            array_map(
                static function (Reversal $reversal): array {
                    $countsByOrderProductUid = [];
                    foreach ($reversal->products as $reversalProduct) {
                        $countsByOrderProductUid[$reversalProduct->orderProductUid] = $reversalProduct->count;
                    }

                    return [$reversal->uid, $reversal->type, $countsByOrderProductUid];
                },
                $reversals
            )
        );
    }

    #[Test]
    public function findByOrderItemSkipsDeletedReturnsAndReturnProducts(): void
    {
        $deletedReversalUid = $this->subject->add(new Reversal(orderItemUid: 1, type: ReversalType::Return, status: ReturnStatus::REQUESTED));
        $keptReversalUid = $this->subject->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::REQUESTED,
            products: [
                new ReversalProduct(orderProductUid: 11, count: 1),
                new ReversalProduct(orderProductUid: 12, count: 1),
            ],
        ));
        $connectionPool = $this->getConnectionPool();
        $connectionPool->getConnectionForTable(self::REVERSAL_TABLE_NAME)
            ->update(self::REVERSAL_TABLE_NAME, ['deleted' => 1], ['uid' => $deletedReversalUid])
        ;
        $connectionPool->getConnectionForTable(self::REVERSAL_PRODUCT_TABLE_NAME)
            ->update(self::REVERSAL_PRODUCT_TABLE_NAME, ['deleted' => 1], ['order_product' => 12])
        ;

        $reversals = $this->subject->findByOrderItem(1);

        self::assertCount(1, $reversals);
        self::assertSame($keptReversalUid, $reversals[0]->uid);
        self::assertCount(1, $reversals[0]->products);
        self::assertSame(11, $reversals[0]->products[0]->orderProductUid);
    }

    #[Test]
    public function findByOrderItemReturnsAnEmptyListForAnOrderWithoutCancellationsAndReturns(): void
    {
        self::assertSame([], $this->subject->findByOrderItem(2));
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
