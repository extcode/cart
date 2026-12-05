<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturn;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProduct;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnRepository;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Fulfillment\ReturnStatus;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(OrderReturnRepository::class)]
final class OrderReturnRepositoryTest extends FunctionalTestCase
{
    use TestingFramework;

    private const CURRENT_DATE = '2026-12-04 10:30:00';

    private const ORDER_RETURN_TABLE_NAME = 'tx_cart_domain_model_order_return';

    private const ORDER_RETURN_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_return_product';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private OrderReturnRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../Fixtures/BaseDatabase.php');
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

        $this->subject = new OrderReturnRepository($this->getConnectionPool(), $context);
    }

    #[Test]
    public function addStoresTheReturnWithItsProductsOnThePageOfTheOrder(): void
    {
        $orderReturnUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Return,
            status: ReturnStatus::RECEIVED,
            products: [
                new OrderReturnProduct(orderProductUid: 11, count: 2, isRestocked: true, condition: ItemCondition::New),
                new OrderReturnProduct(orderProductUid: 12, count: 1, condition: ItemCondition::Damaged),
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
                    'uid' => $orderReturnUid,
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
                self::ORDER_RETURN_TABLE_NAME,
                ['uid', 'pid', 'tstamp', 'crdate', 'item', 'type', 'status', 'reason', 'return_number', 'received_date', 'override_reason', 'note', 'products']
            )
        );
        self::assertSame(
            [
                ['pid' => 105, 'order_return' => $orderReturnUid, 'order_product' => 11, 'count' => 2, 'restock' => 1, 'item_condition' => 'new'],
                ['pid' => 105, 'order_return' => $orderReturnUid, 'order_product' => 12, 'count' => 1, 'restock' => 0, 'item_condition' => 'damaged'],
            ],
            $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['pid', 'order_return', 'order_product', 'count', 'restock', 'item_condition'])
        );
    }

    #[Test]
    public function addStoresAnEmptyConditionForACancellation(): void
    {
        $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new OrderReturnProduct(orderProductUid: 11, count: 1)],
        ));

        self::assertSame(
            [['type' => 'cancellation', 'status' => CancellationStatus::ACCEPTED, 'received_date' => 0]],
            $this->fetchRows(self::ORDER_RETURN_TABLE_NAME, ['type', 'status', 'received_date'])
        );
        self::assertSame(
            [['restock' => 0, 'item_condition' => '']],
            $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['restock', 'item_condition'])
        );
    }

    #[Test]
    public function addCountsTheCancellationsAndReturnsOfTheOrderItem(): void
    {
        $this->subject->add(new OrderReturn(orderItemUid: 1, type: OrderReturnType::Cancellation, status: CancellationStatus::ACCEPTED));
        $this->subject->add(new OrderReturn(orderItemUid: 1, type: OrderReturnType::Return, status: ReturnStatus::REQUESTED));

        self::assertSame(
            [
                ['uid' => 1, 'returns' => 2],
                ['uid' => 2, 'returns' => 0],
            ],
            $this->fetchRows('tx_cart_domain_model_order_item', ['uid', 'returns'])
        );
    }

    #[Test]
    public function addThrowsAnExceptionForAnUnknownOrderItem(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The order item 3 does not exist.', 1796386149));

        $this->subject->add(new OrderReturn(orderItemUid: 3, type: OrderReturnType::Return, status: ReturnStatus::REQUESTED));
    }

    #[Test]
    public function findByUidReturnsTheStoredReturnWithItsProducts(): void
    {
        $orderReturnUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Return,
            status: ReturnStatus::ACCEPTED,
            products: [
                new OrderReturnProduct(orderProductUid: 11, count: 1, isRestocked: true, condition: ItemCondition::Used),
            ],
            reason: 'does not fit',
            returnNumber: 'R-2',
            receivedDate: new DateTimeImmutable('2026-12-03 15:00:00'),
            overrideReason: 'goodwill',
            note: 'customer called',
        ));

        $foundOrderReturn = $this->subject->findByUid($orderReturnUid);

        self::assertInstanceOf(OrderReturn::class, $foundOrderReturn);
        self::assertSame($orderReturnUid, $foundOrderReturn->uid);
        self::assertSame(1, $foundOrderReturn->orderItemUid);
        self::assertSame(OrderReturnType::Return, $foundOrderReturn->type);
        self::assertSame(ReturnStatus::ACCEPTED, $foundOrderReturn->status);
        self::assertSame('does not fit', $foundOrderReturn->reason);
        self::assertSame('R-2', $foundOrderReturn->returnNumber);
        self::assertSame((new DateTimeImmutable('2026-12-03 15:00:00'))->getTimestamp(), $foundOrderReturn->receivedDate?->getTimestamp());
        self::assertSame('goodwill', $foundOrderReturn->overrideReason);
        self::assertSame('customer called', $foundOrderReturn->note);
        self::assertCount(1, $foundOrderReturn->products);
        self::assertSame(11, $foundOrderReturn->products[0]->orderProductUid);
        self::assertSame(1, $foundOrderReturn->products[0]->count);
        self::assertTrue($foundOrderReturn->products[0]->isRestocked);
        self::assertSame(ItemCondition::Used, $foundOrderReturn->products[0]->condition);
        self::assertGreaterThan(0, $foundOrderReturn->products[0]->uid);
    }

    #[Test]
    public function findByUidReturnsACancellationWithoutReceivedDateAndCondition(): void
    {
        $orderReturnUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new OrderReturnProduct(orderProductUid: 12, count: 1)],
        ));

        $foundOrderReturn = $this->subject->findByUid($orderReturnUid);

        self::assertInstanceOf(OrderReturn::class, $foundOrderReturn);
        self::assertSame(OrderReturnType::Cancellation, $foundOrderReturn->type);
        self::assertNull($foundOrderReturn->receivedDate);
        self::assertFalse($foundOrderReturn->products[0]->isRestocked);
        self::assertNull($foundOrderReturn->products[0]->condition);
    }

    #[Test]
    public function findByUidReturnsNullForAnUnknownOrDeletedReturn(): void
    {
        $orderReturnUid = $this->subject->add(new OrderReturn(orderItemUid: 1, type: OrderReturnType::Return, status: ReturnStatus::REQUESTED));
        $this->getConnectionPool()
            ->getConnectionForTable(self::ORDER_RETURN_TABLE_NAME)
            ->update(self::ORDER_RETURN_TABLE_NAME, ['deleted' => 1], ['uid' => $orderReturnUid])
        ;

        self::assertNull($this->subject->findByUid($orderReturnUid));
        self::assertNull($this->subject->findByUid($orderReturnUid + 1));
    }

    #[Test]
    public function changeProductsChangesTheRestockFlagAndTheConditionOfTheGivenProductsOfTheReturn(): void
    {
        $orderReturnUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Return,
            status: ReturnStatus::RECEIVED,
            products: [
                new OrderReturnProduct(orderProductUid: 11, count: 2),
                new OrderReturnProduct(orderProductUid: 12, count: 1, condition: ItemCondition::Used),
            ],
        ));
        $otherOrderReturnUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Return,
            status: ReturnStatus::RECEIVED,
            products: [new OrderReturnProduct(orderProductUid: 11, count: 1)],
        ));
        $orderReturnProducts = $this->subject->findByUid($orderReturnUid)->products ?? [];
        $otherOrderReturnProduct = ($this->subject->findByUid($otherOrderReturnUid)->products ?? [])[0];

        $this->subject->changeProducts(
            $orderReturnUid,
            [
                new OrderReturnProduct(11, 99, isRestocked: true, condition: ItemCondition::Damaged, uid: $orderReturnProducts[0]->uid),
                new OrderReturnProduct(11, 1, isRestocked: true, condition: ItemCondition::Damaged, uid: $otherOrderReturnProduct->uid),
            ],
            new DateTimeImmutable('2026-12-05 09:00:00')
        );

        self::assertSame(
            [
                ['count' => 2, 'restock' => 1, 'item_condition' => 'damaged', 'tstamp' => (new DateTimeImmutable('2026-12-05 09:00:00'))->getTimestamp()],
                ['count' => 1, 'restock' => 0, 'item_condition' => 'used', 'tstamp' => (new DateTimeImmutable(self::CURRENT_DATE))->getTimestamp()],
                ['count' => 1, 'restock' => 0, 'item_condition' => '', 'tstamp' => (new DateTimeImmutable(self::CURRENT_DATE))->getTimestamp()],
            ],
            $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['count', 'restock', 'item_condition', 'tstamp']),
            'The counts, the other products and the products of other returns are kept.'
        );
    }

    #[Test]
    public function findStatusForUpdateReturnsTheStatusWithinATransaction(): void
    {
        $orderReturnUid = $this->subject->add(new OrderReturn(orderItemUid: 1, type: OrderReturnType::Return, status: ReturnStatus::RECEIVED));

        $status = $this->getConnectionPool()->getConnectionForTable(self::ORDER_RETURN_TABLE_NAME)->transactional(
            fn (): ?string => $this->subject->findStatusForUpdate($orderReturnUid)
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
        $cancellationUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new OrderReturnProduct(orderProductUid: 12, count: 1)],
        ));
        $this->subject->add(new OrderReturn(
            orderItemUid: 2,
            type: OrderReturnType::Return,
            status: ReturnStatus::REQUESTED,
            products: [new OrderReturnProduct(orderProductUid: 21, count: 1)],
        ));
        $returnUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Return,
            status: ReturnStatus::REQUESTED,
            products: [new OrderReturnProduct(orderProductUid: 11, count: 2)],
        ));

        $orderReturns = $this->subject->findByOrderItem(1);

        self::assertSame(
            [[$cancellationUid, OrderReturnType::Cancellation, [12 => 1]], [$returnUid, OrderReturnType::Return, [11 => 2]]],
            array_map(
                static function (OrderReturn $orderReturn): array {
                    $countsByOrderProductUid = [];
                    foreach ($orderReturn->products as $orderReturnProduct) {
                        $countsByOrderProductUid[$orderReturnProduct->orderProductUid] = $orderReturnProduct->count;
                    }

                    return [$orderReturn->uid, $orderReturn->type, $countsByOrderProductUid];
                },
                $orderReturns
            )
        );
    }

    #[Test]
    public function findByOrderItemSkipsDeletedReturnsAndReturnProducts(): void
    {
        $deletedOrderReturnUid = $this->subject->add(new OrderReturn(orderItemUid: 1, type: OrderReturnType::Return, status: ReturnStatus::REQUESTED));
        $keptOrderReturnUid = $this->subject->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Return,
            status: ReturnStatus::REQUESTED,
            products: [
                new OrderReturnProduct(orderProductUid: 11, count: 1),
                new OrderReturnProduct(orderProductUid: 12, count: 1),
            ],
        ));
        $connectionPool = $this->getConnectionPool();
        $connectionPool->getConnectionForTable(self::ORDER_RETURN_TABLE_NAME)
            ->update(self::ORDER_RETURN_TABLE_NAME, ['deleted' => 1], ['uid' => $deletedOrderReturnUid])
        ;
        $connectionPool->getConnectionForTable(self::ORDER_RETURN_PRODUCT_TABLE_NAME)
            ->update(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['deleted' => 1], ['order_product' => 12])
        ;

        $orderReturns = $this->subject->findByOrderItem(1);

        self::assertCount(1, $orderReturns);
        self::assertSame($keptOrderReturnUid, $orderReturns[0]->uid);
        self::assertCount(1, $orderReturns[0]->products);
        self::assertSame(11, $orderReturns[0]->products[0]->orderProductUid);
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
