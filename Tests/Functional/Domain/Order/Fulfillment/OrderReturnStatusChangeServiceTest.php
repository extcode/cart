<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use ArrayObject;
use Closure;
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturn;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProduct;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnRepository;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnStatusChangeResult;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Fulfillment\ReturnStatus;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Event\Order\AfterOrderReturnStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeOrderReturnStatusChangeEvent;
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

#[CoversClass(OrderReturnStatusChangeService::class)]
#[CoversClass(OrderReturnStatusChangeResult::class)]
#[CoversClass(BeforeOrderReturnStatusChangeEvent::class)]
#[CoversClass(AfterOrderReturnStatusChangeEvent::class)]
final class OrderReturnStatusChangeServiceTest extends FunctionalTestCase
{
    use TestingFramework;

    private const NOW = '2026-12-04 10:30:00';

    private const ORDER_RETURN_TABLE_NAME = 'tx_cart_domain_model_order_return';

    private const ORDER_SHIPPING_TABLE_NAME = 'tx_cart_domain_model_order_shipping';

    private const ORDER_CHANGE_TABLE_NAME = 'tx_cart_domain_model_order_change';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private OrderReturnStatusChangeService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/Fixtures/OrderWithProducts.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable(self::NOW))
        );

        $subject = $this->get(OrderReturnStatusChangeService::class);
        self::assertInstanceOf(OrderReturnStatusChangeService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function changeChangesTheStatusAndWritesTheChangeToTheOrderHistory(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::REQUESTED);

        $result = $this->subject->change($orderReturn, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED, 'erp_sync', source: OrderChangeSource::Api);

        self::assertTrue($result->isChanged());
        self::assertSame(StatusChangeOutcome::Changed, $result->orderReturnStatusChange->outcome);
        self::assertNull($result->shippingStatusChange);
        self::assertSame(ReturnStatus::RECEIVED, $this->fetchOrderReturnStatus($orderReturn->uid));
        self::assertSame(
            [
                [
                    'item' => 1,
                    'type' => OrderChangeType::RETURN_STATUS,
                    'subject' => 'return:' . $orderReturn->uid,
                    'old_value' => ReturnStatus::REQUESTED,
                    'new_value' => ReturnStatus::RECEIVED,
                    'crdate' => (new DateTimeImmutable(self::NOW))->getTimestamp(),
                    'source' => 'api',
                    'initiator' => 'erp_sync',
                ],
            ],
            $this->fetchOrderChanges()
        );
    }

    #[Test]
    public function receivingAReturnSetsItsReceivedDate(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::REQUESTED);

        $this->subject->change($orderReturn, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED);

        self::assertSame(
            (new DateTimeImmutable(self::NOW))->getTimestamp(),
            $this->findOrderReturn($orderReturn->uid)->receivedDate?->getTimestamp()
        );
    }

    #[Test]
    public function receivingAReturnKeepsAGivenReceivedDate(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::REQUESTED, new DateTimeImmutable('2026-12-01 09:00:00'));

        $this->subject->change($orderReturn, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED);

        self::assertSame(
            (new DateTimeImmutable('2026-12-01 09:00:00'))->getTimestamp(),
            $this->findOrderReturn($orderReturn->uid)->receivedDate?->getTimestamp()
        );
    }

    #[Test]
    public function acceptingACancellationOfEveryShippableProductChangesTheShippingStatusOfTheOrderToCanceled(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Cancellation, CancellationStatus::REQUESTED, products: [
            new OrderReturnProduct(orderProductUid: 11, count: 3),
            new OrderReturnProduct(orderProductUid: 12, count: 1),
        ]);

        $result = $this->subject->change($orderReturn, CancellationStatus::ACCEPTED, CancellationStatus::REQUESTED);

        self::assertTrue($result->isChanged());
        self::assertSame(OrderChangeType::CANCELLATION_STATUS, $result->orderReturnStatusChange->orderChange?->type);
        self::assertSame(StatusChangeOutcome::Changed, $result->shippingStatusChange?->outcome);
        self::assertSame(ShippingStatus::CANCELED, $this->fetchShippingStatus(1));
    }

    #[DataProvider('notAllowedChangeDataProvider')]
    #[Test]
    public function changeDoesNothingForAChangeFromAFinalStatus(OrderReturnType $type, string $fromStatus, string $toStatus): void
    {
        $orderReturn = $this->addOrderReturn($type, $fromStatus);

        $result = $this->subject->change($orderReturn, $toStatus, $fromStatus);

        self::assertSame(StatusChangeOutcome::NotAllowed, $result->orderReturnStatusChange->outcome);
        self::assertSame($fromStatus, $this->fetchOrderReturnStatus($orderReturn->uid));
        self::assertSame([], $this->fetchOrderChanges());
    }

    /**
     * @return iterable<string, array{OrderReturnType, string, string}>
     */
    public static function notAllowedChangeDataProvider(): iterable
    {
        yield 'accepted cancellation' => [OrderReturnType::Cancellation, CancellationStatus::ACCEPTED, CancellationStatus::REJECTED];
        yield 'rejected cancellation' => [OrderReturnType::Cancellation, CancellationStatus::REJECTED, CancellationStatus::ACCEPTED];
        yield 'accepted return' => [OrderReturnType::Return, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED];
        yield 'rejected return' => [OrderReturnType::Return, ReturnStatus::REJECTED, ReturnStatus::REQUESTED];
    }

    #[Test]
    public function changeDoesNothingIfTheStatusIsNotRegisteredForTheType(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Cancellation, CancellationStatus::REQUESTED);

        $result = $this->subject->change($orderReturn, ReturnStatus::RECEIVED, CancellationStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::UnknownStatus, $result->orderReturnStatusChange->outcome);
        self::assertSame(CancellationStatus::REQUESTED, $this->fetchOrderReturnStatus($orderReturn->uid));
    }

    #[Test]
    public function changeDoesNothingIfTheStatusIsNotChanged(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::REQUESTED);

        $result = $this->subject->change($orderReturn, ReturnStatus::REQUESTED, ReturnStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::Unchanged, $result->orderReturnStatusChange->outcome);
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[Test]
    public function changeDoesNothingIfTheCancellationOrReturnHasNotTheExpectedStatusAnymore(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::RECEIVED);

        $result = $this->subject->change($orderReturn, ReturnStatus::ACCEPTED, ReturnStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::Stale, $result->orderReturnStatusChange->outcome);
        self::assertSame(ReturnStatus::RECEIVED, $result->orderReturnStatusChange->storedStatus);
        self::assertSame(ReturnStatus::RECEIVED, $this->fetchOrderReturnStatus($orderReturn->uid));
    }

    #[Test]
    public function changeThrowsExceptionForACancellationOrReturnWhichIsNotStored(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The status can only be changed for stored cancellations and returns.', 1796400010));

        $this->subject->change(
            new OrderReturn(orderItemUid: 1, type: OrderReturnType::Return, status: ReturnStatus::REQUESTED),
            ReturnStatus::RECEIVED,
            ReturnStatus::REQUESTED
        );
    }

    #[Test]
    public function changeDispatchesTheBeforeAndTheAfterEventWithTheCancellationOrReturn(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::REQUESTED);
        /** @var ArrayObject<int, object> $events */
        $events = new ArrayObject();
        $listener = static function (object $event) use ($events): void {
            $events->append($event);
        };
        $this->addEventListener(BeforeOrderReturnStatusChangeEvent::class, $listener, 'before');
        $this->addEventListener(AfterOrderReturnStatusChangeEvent::class, $listener, 'after');

        $this->subject->change($orderReturn, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED, 'erp_sync', source: OrderChangeSource::Api);

        self::assertCount(2, $events);
        [$beforeEvent, $afterEvent] = $events->getArrayCopy();
        self::assertInstanceOf(BeforeOrderReturnStatusChangeEvent::class, $beforeEvent);
        self::assertSame($orderReturn, $beforeEvent->getOrderReturnWithStoredStatus());
        self::assertSame(ReturnStatus::REQUESTED, $beforeEvent->getFromStatus());
        self::assertSame(ReturnStatus::RECEIVED, $beforeEvent->getToStatus());
        self::assertSame(OrderChangeSource::Api, $beforeEvent->getSource());
        self::assertSame('erp_sync', $beforeEvent->getInitiator());
        self::assertSame(0, $beforeEvent->getBackendUserUid());
        self::assertInstanceOf(AfterOrderReturnStatusChangeEvent::class, $afterEvent);
        self::assertSame(ReturnStatus::RECEIVED, $afterEvent->getOrderReturnWithNewStatus()->status, 'The return has the new status already.');
        self::assertNotNull($afterEvent->getOrderReturnWithNewStatus()->receivedDate);
        self::assertSame($orderReturn->products, $afterEvent->getOrderReturnWithNewStatus()->products);
        self::assertSame(ReturnStatus::REQUESTED, $afterEvent->getFromStatus());
        self::assertSame(ReturnStatus::RECEIVED, $afterEvent->getToStatus());
        self::assertSame('return:' . $orderReturn->uid, $afterEvent->getOrderChange()->subject);
    }

    #[Test]
    public function aVetoOfABeforeEventListenerPreventsTheChange(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::RECEIVED);
        $this->addEventListener(
            BeforeOrderReturnStatusChangeEvent::class,
            static function (BeforeOrderReturnStatusChangeEvent $event): void {
                $event->veto('Check the condition of the products first.');
            }
        );

        $result = $this->subject->change($orderReturn, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

        self::assertSame(StatusChangeOutcome::Vetoed, $result->orderReturnStatusChange->outcome);
        self::assertSame('Check the condition of the products first.', $result->orderReturnStatusChange->vetoReason);
        self::assertSame(ReturnStatus::RECEIVED, $this->fetchOrderReturnStatus($orderReturn->uid));
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[Test]
    public function errorsOfAfterEventListenersAreReturnedAndTheStatusIsChangedAnyway(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::RECEIVED);
        $this->addEventListener(
            AfterOrderReturnStatusChangeEvent::class,
            static function (AfterOrderReturnStatusChangeEvent $event): void {
                $event->addError('The products could not be restocked.');
            }
        );

        $result = $this->subject->change($orderReturn, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

        self::assertTrue($result->isChanged());
        self::assertSame(['The products could not be restocked.'], $result->orderReturnStatusChange->errors);
        self::assertSame(ReturnStatus::ACCEPTED, $this->fetchOrderReturnStatus($orderReturn->uid));
    }

    /**
     * @param null|list<OrderReturnProduct> $products
     */
    private function addOrderReturn(OrderReturnType $type, string $status, ?DateTimeImmutable $receivedDate = null, ?array $products = null): OrderReturn
    {
        return $this->findOrderReturn($this->createOrderReturnRepository()->add(new OrderReturn(
            orderItemUid: 1,
            type: $type,
            status: $status,
            products: $products ?? [new OrderReturnProduct(orderProductUid: 11, count: 1)],
            receivedDate: $receivedDate,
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

    private function addEventListener(string $eventClass, Closure $listener, string $name = 'listener'): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . $name . '--' . md5($eventClass);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener($eventClass, $identifier);
    }

    private function fetchOrderReturnStatus(int $orderReturnUid): mixed
    {
        return $this->fetchStatus(self::ORDER_RETURN_TABLE_NAME, $orderReturnUid);
    }

    private function fetchShippingStatus(int $shippingUid): mixed
    {
        return $this->fetchStatus(self::ORDER_SHIPPING_TABLE_NAME, $shippingUid);
    }

    private function fetchStatus(string $table, int $uid): mixed
    {
        $row = $this->getConnectionPool()->getConnectionForTable($table)
            ->select(['status'], $table, ['uid' => $uid])
            ->fetchAssociative()
        ;

        return is_array($row) ? $row['status'] : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchOrderChanges(): array
    {
        return $this->getConnectionPool()->getConnectionForTable(self::ORDER_CHANGE_TABLE_NAME)
            ->select(
                ['item', 'type', 'subject', 'old_value', 'new_value', 'crdate', 'source', 'initiator'],
                self::ORDER_CHANGE_TABLE_NAME,
                [],
                [],
                ['uid' => 'ASC']
            )
            ->fetchAllAssociative()
        ;
    }
}
