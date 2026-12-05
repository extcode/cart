<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturn;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProduct;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProductChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnRepository;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Fulfillment\ReturnStatus;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(OrderReturnProductChangeService::class)]
final class OrderReturnProductChangeServiceTest extends FunctionalTestCase
{
    use TestingFramework;

    private const NOW = '2026-12-05 10:30:00';

    private const ORDER_CHANGE_TABLE_NAME = 'tx_cart_domain_model_order_change';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private OrderReturnProductChangeService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/Fixtures/OrderWithProducts.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable(self::NOW))
        );

        $subject = $this->get(OrderReturnProductChangeService::class);
        self::assertInstanceOf(OrderReturnProductChangeService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function changeChangesTheConditionAndTheRestockFlagAndWritesTheChangedProductsToTheOrderHistory(): void
    {
        $orderReturn = $this->addReturn(ReturnStatus::RECEIVED);
        [$book, $mug] = $orderReturn->products;

        $result = $this->subject->change(
            $orderReturn,
            [
                new OrderReturnProduct($book->orderProductUid, 99, isRestocked: true, condition: ItemCondition::New, uid: $book->uid),
                new OrderReturnProduct($mug->orderProductUid, $mug->count, isRestocked: false, condition: ItemCondition::Damaged, uid: $mug->uid),
            ],
            ReturnStatus::RECEIVED,
            'erp_sync',
            source: OrderChangeSource::Api
        );

        self::assertSame(StatusChangeOutcome::Changed, $result->outcome);
        self::assertEquals(
            [
                new OrderReturnProduct(11, 2, isRestocked: true, condition: ItemCondition::New, uid: $book->uid),
                new OrderReturnProduct(12, 1, isRestocked: false, condition: ItemCondition::Damaged, uid: $mug->uid),
            ],
            $this->findOrderReturn($orderReturn->uid)->products,
            'The counts are kept.'
        );
        self::assertSame(
            [
                [
                    'item' => 1,
                    'type' => OrderChangeType::ORDER_RETURN_PRODUCTS,
                    'subject' => 'return:' . $orderReturn->uid,
                    'old_value' => '',
                    'new_value' => '',
                    'crdate' => (new DateTimeImmutable(self::NOW))->getTimestamp(),
                    'source' => 'api',
                    'initiator' => 'erp_sync',
                    'data' => json_encode(['products' => [['orderProduct' => 11, 'count' => 2, 'condition' => 'new', 'restock' => true]]]),
                ],
            ],
            $this->fetchOrderChanges(),
            'Only the changed products are written to the order history.'
        );
    }

    #[Test]
    public function changeChangesNothingIfTheProductsAreUnchanged(): void
    {
        $orderReturn = $this->addReturn(ReturnStatus::REQUESTED);

        $result = $this->subject->change($orderReturn, $orderReturn->products, ReturnStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::Unchanged, $result->outcome);
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[DataProvider('finalStatusDataProvider')]
    #[Test]
    public function changeChangesNothingOfAnAcceptedOrRejectedReturn(string $status): void
    {
        $orderReturn = $this->addReturn($status);

        $result = $this->subject->change($orderReturn, self::withRestockFlag($orderReturn->products), $status);

        self::assertSame(StatusChangeOutcome::NotAllowed, $result->outcome);
        self::assertEquals($orderReturn->products, $this->findOrderReturn($orderReturn->uid)->products);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function finalStatusDataProvider(): iterable
    {
        yield 'accepted' => [ReturnStatus::ACCEPTED];
        yield 'rejected' => [ReturnStatus::REJECTED];
    }

    #[Test]
    public function changeChangesNothingIfTheStatusWasChangedInTheMeantime(): void
    {
        $orderReturn = $this->addReturn(ReturnStatus::ACCEPTED);

        $result = $this->subject->change($orderReturn, self::withRestockFlag($orderReturn->products), ReturnStatus::RECEIVED);

        self::assertSame(StatusChangeOutcome::Stale, $result->outcome);
        self::assertSame(ReturnStatus::ACCEPTED, $result->storedStatus);
        self::assertEquals($orderReturn->products, $this->findOrderReturn($orderReturn->uid)->products);
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[Test]
    public function changeThrowsAnExceptionForAProductOfAnotherReturn(): void
    {
        $orderReturn = $this->addReturn(ReturnStatus::REQUESTED);
        $otherOrderReturn = $this->addReturn(ReturnStatus::REQUESTED);

        $this->expectExceptionObject(new InvalidArgumentException(
            'The product ' . $otherOrderReturn->products[0]->uid . ' does not belong to the return ' . $orderReturn->uid . '.',
            1796400022
        ));

        $this->subject->change($orderReturn, self::withRestockFlag($otherOrderReturn->products), ReturnStatus::REQUESTED);
    }

    #[Test]
    public function changeThrowsAnExceptionForAConditionOfACancellation(): void
    {
        $cancellation = $this->findOrderReturn($this->createOrderReturnRepository()->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Cancellation,
            status: CancellationStatus::REQUESTED,
            products: [new OrderReturnProduct(orderProductUid: 11, count: 1)],
        )));
        $cancellationProduct = $cancellation->products[0];

        $this->expectExceptionObject(new InvalidArgumentException('The products of a cancellation have no condition.', 1796400023));

        $this->subject->change(
            $cancellation,
            [new OrderReturnProduct(11, 1, condition: ItemCondition::Used, uid: $cancellationProduct->uid)],
            CancellationStatus::REQUESTED
        );
    }

    #[Test]
    public function changeThrowsAnExceptionForAReturnWhichIsNotStored(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The products can only be changed for stored cancellations and returns.', 1796400021));

        $this->subject->change(new OrderReturn(1, OrderReturnType::Return, ReturnStatus::REQUESTED), [], ReturnStatus::REQUESTED);
    }

    /**
     * @param list<OrderReturnProduct> $orderReturnProducts
     *
     * @return list<OrderReturnProduct>
     */
    private static function withRestockFlag(array $orderReturnProducts): array
    {
        return array_map(
            static fn (OrderReturnProduct $product): OrderReturnProduct => new OrderReturnProduct(
                $product->orderProductUid,
                $product->count,
                isRestocked: true,
                condition: $product->condition,
                uid: $product->uid
            ),
            $orderReturnProducts
        );
    }

    private function addReturn(string $status): OrderReturn
    {
        return $this->findOrderReturn($this->createOrderReturnRepository()->add(new OrderReturn(
            orderItemUid: 1,
            type: OrderReturnType::Return,
            status: $status,
            products: [
                new OrderReturnProduct(orderProductUid: 11, count: 2, condition: ItemCondition::Used),
                new OrderReturnProduct(orderProductUid: 12, count: 1, condition: ItemCondition::Damaged),
            ],
        )));
    }

    private function findOrderReturn(int $orderReturnUid): OrderReturn
    {
        $orderReturn = $this->createOrderReturnRepository()->findByUid($orderReturnUid);
        self::assertInstanceOf(OrderReturn::class, $orderReturn);

        return $orderReturn;
    }

    private function createOrderReturnRepository(): OrderReturnRepository
    {
        return new OrderReturnRepository($this->getConnectionPool(), GeneralUtility::makeInstance(Context::class));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchOrderChanges(): array
    {
        return $this->getConnectionPool()->getConnectionForTable(self::ORDER_CHANGE_TABLE_NAME)
            ->select(
                ['item', 'type', 'subject', 'old_value', 'new_value', 'crdate', 'source', 'initiator', 'data'],
                self::ORDER_CHANGE_TABLE_NAME,
                [],
                [],
                ['uid' => 'ASC']
            )
            ->fetchAllAssociative()
        ;
    }
}
