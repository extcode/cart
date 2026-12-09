<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use ArrayObject;
use Closure;
use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Event\Order\AfterReversalCreationEvent;
use Extcode\Cart\Event\Order\BeforeReversalCreationEvent;
use Extcode\Cart\EventListener\Order\Fulfillment\VetoNotCancelableOrNotReturnableProducts;
use Extcode\Cart\Tests\Functional\Domain\Order\History\OrderChangeContextTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ReversalCreationService::class)]
#[CoversClass(ReversalCreationResult::class)]
#[CoversClass(BeforeReversalCreationEvent::class)]
#[CoversClass(AfterReversalCreationEvent::class)]
#[CoversClass(VetoNotCancelableOrNotReturnableProducts::class)]
final class ReversalCreationServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const NOW = '2026-12-04 10:30:00';

    private const REVERSAL_TABLE_NAME = 'tx_cart_domain_model_order_reversal';

    private const REVERSAL_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_reversal_product';

    private const ORDER_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_product';

    private const ORDER_SHIPPING_TABLE_NAME = 'tx_cart_domain_model_order_shipping';

    private const ORDER_CHANGE_TABLE_NAME = 'tx_cart_domain_model_order_change';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private ReversalCreationService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderWithProducts.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable(self::NOW))
        );

        $subject = $this->get(ReversalCreationService::class);
        self::assertInstanceOf(ReversalCreationService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function createStoresTheCancellationAndWritesItToTheOrderHistory(): void
    {
        $result = $this->subject->create(
            new Reversal(
                orderItemUid: 1,
                type: ReversalType::Cancellation,
                status: CancellationStatus::REQUESTED,
                products: [
                    new ReversalProduct(orderProductUid: 11, count: 2),
                    new ReversalProduct(orderProductUid: 13, count: 1),
                ],
                reason: 'ordered twice',
            ),
            context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync')
        );

        self::assertSame(ReversalCreationOutcome::Created, $result->outcome);
        self::assertTrue($result->isCreated());
        self::assertNotNull($result->reversal);
        self::assertGreaterThan(0, $result->reversal->uid);
        self::assertSame('ordered twice', $result->reversal->reason);
        self::assertSame(
            [[11, 2], [13, 1]],
            array_map(
                static fn (ReversalProduct $reversalProduct): array => [$reversalProduct->orderProductUid, $reversalProduct->count],
                $result->reversal->products
            )
        );
        self::assertSame(
            [
                [
                    'item' => 1,
                    'type' => OrderChangeType::CANCELLATION_STATUS,
                    'subject' => 'reversal:' . $result->reversal->uid,
                    'old_value' => '',
                    'new_value' => CancellationStatus::REQUESTED,
                    'data' => '{"products":[{"orderProduct":11,"count":2},{"orderProduct":13,"count":1}]}',
                    'crdate' => (new DateTimeImmutable(self::NOW))->getTimestamp(),
                    'source' => 'api',
                    'initiator' => 'erp_sync',
                ],
            ],
            $this->fetchOrderChanges()
        );
        self::assertSame($this->fetchOrderChangeUids(), [$result->orderChange?->uid]);
        self::assertSame('', $result->vetoReason);
        self::assertNull($result->shippingStatusChange);
        self::assertSame(ShippingStatus::OPEN, $this->fetchShippingStatus(1));
    }

    #[Test]
    public function createChangesTheShippingStatusOfTheOrderToCanceledIfEveryShippableProductIsCanceled(): void
    {
        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 3), new ReversalProduct(orderProductUid: 12, count: 1)],
        ));

        self::assertTrue($result->isCreated());
        self::assertSame(StatusChangeOutcome::Changed, $result->shippingStatusChange?->outcome);
        self::assertSame(ShippingStatus::CANCELED, $this->fetchShippingStatus(1));
    }

    #[Test]
    public function createStoresNothingIfACancellationExceedsTheCountAvailableForCancellation(): void
    {
        self::addShipment(ShipmentStatus::OPEN, 2);
        $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::REQUESTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
        ));
        $orderChangeUids = $this->fetchOrderChangeUids();

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 2), new ReversalProduct(orderProductUid: 12, count: 1)],
        ));

        self::assertSame(ReversalCreationOutcome::QuantityExceeded, $result->outcome);
        self::assertFalse($result->isCreated());
        self::assertSame([11, 12], $result->exceededOrderProductUids);
        self::assertNull($result->reversal);
        self::assertCount(1, $this->fetchRows(self::REVERSAL_TABLE_NAME));
        self::assertCount(1, $this->fetchRows(self::REVERSAL_PRODUCT_TABLE_NAME));
        self::assertSame($orderChangeUids, $this->fetchOrderChangeUids());
    }

    #[Test]
    public function theCountOfARejectedCancellationIsAvailableForCancellationAgain(): void
    {
        (new PhpDataSet())->import([
            self::REVERSAL_TABLE_NAME => [
                ['uid' => 1, 'pid' => 105, 'item' => 1, 'type' => ReversalType::Cancellation->value, 'status' => CancellationStatus::REJECTED, 'products' => 1],
            ],
            self::REVERSAL_PRODUCT_TABLE_NAME => [
                ['uid' => 1, 'pid' => 105, 'reversal' => 1, 'order_product' => 11, 'count' => 3],
            ],
        ]);

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 3)],
        ));

        self::assertTrue($result->isCreated());
    }

    #[Test]
    public function createStoresAReturnOfShippedProductsWithoutChangingTheShippingStatus(): void
    {
        self::addShipment(ShipmentStatus::SHIPPED, 2);
        $this->setShippingStatus(1, ShippingStatus::PARTIALLY_SHIPPED);

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::REQUESTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 2)],
            returnNumber: 'R-1',
        ));

        self::assertTrue($result->isCreated());
        self::assertSame('R-1', $result->reversal?->returnNumber);
        self::assertNull($result->reversal->receivedDate);
        self::assertSame(OrderChangeType::RETURN_STATUS, $result->orderChange?->type);
        self::assertNull($result->shippingStatusChange);
        self::assertSame(ShippingStatus::PARTIALLY_SHIPPED, $this->fetchShippingStatus(1));
    }

    #[Test]
    public function createStoresNothingIfAReturnExceedsTheShippedCount(): void
    {
        self::addShipment(ShipmentStatus::SHIPPED, 2);
        $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::REQUESTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 1)],
        ));

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::REQUESTED,
            products: [new ReversalProduct(orderProductUid: 11, count: 2), new ReversalProduct(orderProductUid: 12, count: 1)],
        ));

        self::assertSame(ReversalCreationOutcome::QuantityExceeded, $result->outcome);
        self::assertSame([11, 12], $result->exceededOrderProductUids);
        self::assertCount(1, $this->fetchRows(self::REVERSAL_TABLE_NAME));
    }

    #[Test]
    public function createSetsTheReceivedDateOfAReturnCreatedAsReceived(): void
    {
        self::addShipment(ShipmentStatus::SHIPPED, 1);

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Return,
            status: ReturnStatus::RECEIVED,
            products: [new ReversalProduct(orderProductUid: 11, count: 1)],
        ));

        self::assertSame((new DateTimeImmutable(self::NOW))->getTimestamp(), $result->reversal?->receivedDate?->getTimestamp());
    }

    #[DataProvider('notCancelableOrNotReturnableDataProvider')]
    #[Test]
    public function createDoesNotStoreACancellationOfAProductWhichIsNotCancelableOrAReturnOfAProductWhichIsNotReturnable(
        ReversalType $type,
        string $status,
        string $flag,
        string $expectedVetoReason
    ): void {
        self::addShipment(ShipmentStatus::SHIPPED, 1);
        $this->setOrderProductFlag(12, $flag);

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: $type,
            status: $status,
            products: [new ReversalProduct(orderProductUid: 11, count: 1), new ReversalProduct(orderProductUid: 12, count: 1)],
            overrideReason: 'goodwill',
        ), context: $this->createOrderChangeContext(OrderChangeSource::Frontend));

        self::assertSame(ReversalCreationOutcome::Vetoed, $result->outcome);
        self::assertSame($expectedVetoReason, $result->vetoReason);
        self::assertSame([], $this->fetchRows(self::REVERSAL_TABLE_NAME));
        self::assertSame([], $this->fetchOrderChangeUids());
    }

    /**
     * @return iterable<string, array{ReversalType, string, string, string}>
     */
    public static function notCancelableOrNotReturnableDataProvider(): iterable
    {
        yield 'cancellation' => [ReversalType::Cancellation, CancellationStatus::ACCEPTED, 'cancelable', 'A product is not cancelable.'];
        yield 'return' => [ReversalType::Return, ReturnStatus::REQUESTED, 'returnable', 'A product is not returnable.'];
    }

    #[Test]
    public function anEditorInTheBackendOverridesAVetoWithAReason(): void
    {
        $this->setOrderProductFlag(12, 'cancelable');

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
            overrideReason: 'goodwill',
        ), context: $this->createOrderChangeContext(OrderChangeSource::Backend));

        self::assertTrue($result->isCreated());
        self::assertSame('A product is not cancelable.', $result->vetoReason);
        self::assertSame('goodwill', $result->reversal?->overrideReason);
        self::assertSame(
            '{"products":[{"orderProduct":12,"count":1}],"vetoReason":"A product is not cancelable.","overrideReason":"goodwill"}',
            $this->fetchOrderChanges()[0]['data'] ?? null
        );
    }

    #[Test]
    public function aVetoIsNotOverriddenWithoutAReason(): void
    {
        $this->setOrderProductFlag(12, 'cancelable');

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
            overrideReason: ' ',
        ), context: $this->createOrderChangeContext(OrderChangeSource::Backend));

        self::assertSame(ReversalCreationOutcome::Vetoed, $result->outcome);
    }

    #[Test]
    public function createDoesNotStoreTheOverrideReasonWithoutAVeto(): void
    {
        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
            overrideReason: 'goodwill',
        ), context: $this->createOrderChangeContext(OrderChangeSource::Backend));

        self::assertTrue($result->isCreated());
        self::assertSame('', $result->reversal?->overrideReason);
        self::assertSame('{"products":[{"orderProduct":12,"count":1}]}', $this->fetchOrderChanges()[0]['data'] ?? null);
    }

    #[Test]
    public function createDispatchesTheBeforeAndTheAfterEvent(): void
    {
        /** @var ArrayObject<int, object> $events */
        $events = new ArrayObject();
        $listener = static function (object $event) use ($events): void {
            $events->append($event);
        };
        $this->addEventListener(BeforeReversalCreationEvent::class, $listener, 'before');
        $this->addEventListener(AfterReversalCreationEvent::class, $listener, 'after');

        $reversal = new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
            overrideReason: 'goodwill',
        );
        $result = $this->subject->create($reversal, context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync'));

        self::assertCount(2, $events);
        [$beforeEvent, $afterEvent] = $events->getArrayCopy();
        self::assertInstanceOf(BeforeReversalCreationEvent::class, $beforeEvent);
        self::assertSame($reversal->products, $beforeEvent->getReversal()->products);
        self::assertSame('', $beforeEvent->getReversal()->overrideReason, 'A listener does not know whether the veto is overridden.');
        self::assertSame(1, $beforeEvent->getOrderProductQuantities()->findByOrderProductUid(12)?->getCountAvailableForCancellation());
        self::assertSame(OrderChangeSource::Api, $beforeEvent->getSource());
        self::assertSame('erp_sync', $beforeEvent->getInitiator());
        self::assertSame(0, $beforeEvent->getBackendUserUid());
        self::assertInstanceOf(AfterReversalCreationEvent::class, $afterEvent);
        self::assertSame($result->reversal, $afterEvent->getReversal());
        self::assertSame($result->orderChange, $afterEvent->getOrderChange());
    }

    #[Test]
    public function errorsOfAfterEventListenersAreReturnedAndTheCancellationIsStoredAnyway(): void
    {
        $this->addEventListener(
            AfterReversalCreationEvent::class,
            static function (AfterReversalCreationEvent $event): void {
                $event->addError('The confirmation could not be sent.');
            }
        );

        $result = $this->subject->create(new Reversal(
            orderItemUid: 1,
            type: ReversalType::Cancellation,
            status: CancellationStatus::ACCEPTED,
            products: [new ReversalProduct(orderProductUid: 12, count: 1)],
        ));

        self::assertTrue($result->isCreated());
        self::assertSame(['The confirmation could not be sent.'], $result->errors);
        self::assertCount(1, $this->fetchRows(self::REVERSAL_TABLE_NAME));
    }

    #[DataProvider('invalidReversalDataProvider')]
    #[Test]
    public function createThrowsExceptionForAnInvalidCancellationOrReturn(Reversal $reversal, int $expectedExceptionCode): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode($expectedExceptionCode);

        try {
            $this->subject->create($reversal);
        } finally {
            self::assertSame([], $this->fetchRows(self::REVERSAL_TABLE_NAME));
            self::assertSame([], $this->fetchOrderChangeUids());
        }
    }

    /**
     * @return iterable<string, array{Reversal, int}>
     */
    public static function invalidReversalDataProvider(): iterable
    {
        $products = [new ReversalProduct(orderProductUid: 11, count: 1)];
        $cancellation = ReversalType::Cancellation;

        yield 'stored already' => [
            new Reversal(orderItemUid: 1, type: $cancellation, status: CancellationStatus::ACCEPTED, products: $products, uid: 5),
            1796400001,
        ];
        yield 'rejected' => [
            new Reversal(orderItemUid: 1, type: $cancellation, status: CancellationStatus::REJECTED, products: $products),
            1796400002,
        ];
        yield 'status of a return' => [
            new Reversal(orderItemUid: 1, type: $cancellation, status: ReturnStatus::RECEIVED, products: $products),
            1796400002,
        ];
        yield 'without products' => [
            new Reversal(orderItemUid: 1, type: $cancellation, status: CancellationStatus::ACCEPTED),
            1796400003,
        ];
        yield 'count 0' => [
            new Reversal(orderItemUid: 1, type: $cancellation, status: CancellationStatus::ACCEPTED, products: [new ReversalProduct(orderProductUid: 11, count: 0)]),
            1796400004,
        ];
        yield 'product of another order' => [
            new Reversal(orderItemUid: 1, type: $cancellation, status: CancellationStatus::ACCEPTED, products: [new ReversalProduct(orderProductUid: 21, count: 1)]),
            1796400006,
        ];
        yield 'order which does not exist' => [
            new Reversal(orderItemUid: 99, type: $cancellation, status: CancellationStatus::ACCEPTED, products: $products),
            1796400006,
        ];
    }

    private static function addShipment(string $status, int $countOfFirstProduct): void
    {
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_shipment' => [
                ['uid' => 1, 'pid' => 105, 'item' => 1, 'status' => $status, 'products' => 1],
            ],
            'tx_cart_domain_model_order_shipment_product' => [
                ['uid' => 1, 'pid' => 105, 'shipment' => 1, 'order_product' => 11, 'count' => $countOfFirstProduct],
            ],
        ]);
    }

    private function setOrderProductFlag(int $orderProductUid, string $flag): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::ORDER_PRODUCT_TABLE_NAME)
            ->update(self::ORDER_PRODUCT_TABLE_NAME, [$flag => 0], ['uid' => $orderProductUid])
        ;
    }

    private function addEventListener(string $eventClass, Closure $listener, string $name = 'listener'): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . $name . '--' . md5($eventClass);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener($eventClass, $identifier);
    }

    private function fetchShippingStatus(int $shippingUid): mixed
    {
        $row = $this->getConnectionPool()->getConnectionForTable(self::ORDER_SHIPPING_TABLE_NAME)
            ->select(['status'], self::ORDER_SHIPPING_TABLE_NAME, ['uid' => $shippingUid])
            ->fetchAssociative()
        ;

        return is_array($row) ? $row['status'] : null;
    }

    private function setShippingStatus(int $shippingUid, string $status): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::ORDER_SHIPPING_TABLE_NAME)
            ->update(self::ORDER_SHIPPING_TABLE_NAME, ['status' => $status], ['uid' => $shippingUid])
        ;
    }

    /**
     * @return list<int>
     */
    private function fetchOrderChangeUids(): array
    {
        return array_map(
            static fn (array $row): int => is_numeric($row['uid']) ? (int) $row['uid'] : 0,
            $this->fetchRows(self::ORDER_CHANGE_TABLE_NAME, ['uid'])
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchOrderChanges(): array
    {
        return $this->fetchRows(
            self::ORDER_CHANGE_TABLE_NAME,
            ['item', 'type', 'subject', 'old_value', 'new_value', 'data', 'crdate', 'source', 'initiator']
        );
    }

    /**
     * @param list<string> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function fetchRows(string $table, array $columns = ['*']): array
    {
        return $this->getConnectionPool()->getConnectionForTable($table)
            ->select($columns, $table, [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative()
        ;
    }
}
