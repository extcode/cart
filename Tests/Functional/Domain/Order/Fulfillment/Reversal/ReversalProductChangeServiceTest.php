<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProductChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Tests\Functional\Domain\Order\History\OrderChangeContextTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ReversalProductChangeService::class)]
final class ReversalProductChangeServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const NOW = '2026-12-05 10:30:00';

    private const ORDER_CHANGE_TABLE_NAME = 'tx_cart_domain_model_order_change';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private ReversalProductChangeService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderWithProducts.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable(self::NOW))
        );

        $subject = $this->get(ReversalProductChangeService::class);
        self::assertInstanceOf(ReversalProductChangeService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function changeChangesTheConditionAndTheRestockFlagAndWritesTheChangedProductsToTheOrderHistory(): void
    {
        $reversal = $this->addReturn(ReturnStatus::RECEIVED);
        [$book, $mug] = $reversal->products;

        $result = $this->subject->change(
            $reversal,
            [
                new ReversalProduct($book->orderProductUid, 99, isRestocked: true, condition: ItemCondition::New, uid: $book->uid),
                new ReversalProduct($mug->orderProductUid, $mug->count, isRestocked: false, condition: ItemCondition::Damaged, uid: $mug->uid),
            ],
            ReturnStatus::RECEIVED,
            context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync')
        );

        self::assertSame(StatusChangeOutcome::Changed, $result->outcome);
        self::assertEquals(
            [
                new ReversalProduct(11, 2, isRestocked: true, condition: ItemCondition::New, uid: $book->uid),
                new ReversalProduct(12, 1, isRestocked: false, condition: ItemCondition::Damaged, uid: $mug->uid),
            ],
            $this->findReversal($reversal->uid)->products,
            'The counts are kept.'
        );
        self::assertSame(
            [
                [
                    'item' => 1,
                    'type' => OrderChangeType::REVERSAL_PRODUCTS,
                    'subject' => 'reversal:' . $reversal->uid,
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
        $reversal = $this->addReturn(ReturnStatus::REQUESTED);

        $result = $this->subject->change($reversal, $reversal->products, ReturnStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::Unchanged, $result->outcome);
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[DataProvider('finalStatusDataProvider')]
    #[Test]
    public function changeChangesNothingOfAnAcceptedOrRejectedReturn(string $status): void
    {
        $reversal = $this->addReturn($status);

        $result = $this->subject->change($reversal, self::withRestockFlag($reversal->products), $status);

        self::assertSame(StatusChangeOutcome::NotAllowed, $result->outcome);
        self::assertEquals($reversal->products, $this->findReversal($reversal->uid)->products);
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
        $reversal = $this->addReturn(ReturnStatus::ACCEPTED);

        $result = $this->subject->change($reversal, self::withRestockFlag($reversal->products), ReturnStatus::RECEIVED);

        self::assertSame(StatusChangeOutcome::Stale, $result->outcome);
        self::assertSame(ReturnStatus::ACCEPTED, $result->storedStatus);
        self::assertEquals($reversal->products, $this->findReversal($reversal->uid)->products);
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[Test]
    public function changeThrowsAnExceptionForAProductOfAnotherReturn(): void
    {
        $reversal = $this->addReturn(ReturnStatus::REQUESTED);
        $otherReversal = $this->addReturn(ReturnStatus::REQUESTED);

        $this->expectExceptionObject(new InvalidArgumentException(
            'The product ' . $otherReversal->products[0]->uid . ' does not belong to the return ' . $reversal->uid . '.',
            1796400022
        ));

        $this->subject->change($reversal, self::withRestockFlag($otherReversal->products), ReturnStatus::REQUESTED);
    }

    #[Test]
    public function changeThrowsAnExceptionForAConditionOfACancellation(): void
    {
        $cancellation = $this->findReversal($this->createReversalRepository()->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::REQUESTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 1)],
        )));
        $cancellationProduct = $cancellation->products[0];

        $this->expectExceptionObject(new InvalidArgumentException('The products of a cancellation have no condition.', 1796400023));

        $this->subject->change(
            $cancellation,
            [new ReversalProduct(11, 1, condition: ItemCondition::Used, uid: $cancellationProduct->uid)],
            CancellationStatus::REQUESTED
        );
    }

    #[Test]
    public function changeThrowsAnExceptionForAReturnWhichIsNotStored(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The products can only be changed for stored cancellations and returns.', 1796400021));

        $this->subject->change(new Reversal(1, ReversalType::Return, ReturnStatus::REQUESTED), [], ReturnStatus::REQUESTED);
    }

    /**
     * @param list<ReversalProduct> $reversalProducts
     *
     * @return list<ReversalProduct>
     */
    private static function withRestockFlag(array $reversalProducts): array
    {
        return array_map(
            static fn (ReversalProduct $product): ReversalProduct => new ReversalProduct(
                $product->orderProductUid,
                $product->count,
                isRestocked: true,
                condition: $product->condition,
                uid: $product->uid
            ),
            $reversalProducts
        );
    }

    private function addReturn(string $status): Reversal
    {
        return $this->findReversal($this->createReversalRepository()->add(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: $status,
            products: [
                new ReversalProduct(orderProductUid: 11, count: 2, condition: ItemCondition::Used),
                new ReversalProduct(orderProductUid: 12, count: 1, condition: ItemCondition::Damaged),
            ],
        )));
    }

    private function findReversal(int $reversalUid): Reversal
    {
        $reversal = $this->createReversalRepository()->findByUid($reversalUid);
        self::assertInstanceOf(Reversal::class, $reversal);

        return $reversal;
    }

    private function createReversalRepository(): ReversalRepository
    {
        return new ReversalRepository($this->getConnectionPool(), GeneralUtility::makeInstance(Context::class));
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
