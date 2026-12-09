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
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalStatusChangeResult;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Event\Order\AfterReversalStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeReversalStatusChangeEvent;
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

#[CoversClass(ReversalStatusChangeService::class)]
#[CoversClass(ReversalStatusChangeResult::class)]
#[CoversClass(BeforeReversalStatusChangeEvent::class)]
#[CoversClass(AfterReversalStatusChangeEvent::class)]
final class ReversalStatusChangeServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const NOW = '2026-12-04 10:30:00';

    private const REVERSAL_TABLE_NAME = 'tx_cart_domain_model_order_reversal';

    private const ORDER_SHIPPING_TABLE_NAME = 'tx_cart_domain_model_order_shipping';

    private const ORDER_CHANGE_TABLE_NAME = 'tx_cart_domain_model_order_change';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private ReversalStatusChangeService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderWithProducts.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable(self::NOW))
        );

        $subject = $this->get(ReversalStatusChangeService::class);
        self::assertInstanceOf(ReversalStatusChangeService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function changeChangesTheStatusAndWritesTheChangeToTheOrderHistory(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::REQUESTED);

        $result = $this->subject->change($reversal, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED, context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync'));

        self::assertTrue($result->isChanged());
        self::assertSame(StatusChangeOutcome::Changed, $result->reversalStatusChange->outcome);
        self::assertNull($result->shippingStatusChange);
        self::assertSame(ReturnStatus::RECEIVED, $this->fetchReversalStatus($reversal->uid));
        self::assertSame(
            [
                [
                    'item' => 1,
                    'type' => OrderChangeType::RETURN_STATUS,
                    'subject' => 'reversal:' . $reversal->uid,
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
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::REQUESTED);

        $this->subject->change($reversal, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED);

        self::assertSame(
            (new DateTimeImmutable(self::NOW))->getTimestamp(),
            $this->findReversal($reversal->uid)->receivedDate?->getTimestamp()
        );
    }

    #[Test]
    public function receivingAReturnKeepsAGivenReceivedDate(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::REQUESTED, new DateTimeImmutable('2026-12-01 09:00:00'));

        $this->subject->change($reversal, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED);

        self::assertSame(
            (new DateTimeImmutable('2026-12-01 09:00:00'))->getTimestamp(),
            $this->findReversal($reversal->uid)->receivedDate?->getTimestamp()
        );
    }

    #[Test]
    public function acceptingACancellationOfEveryShippableProductChangesTheShippingStatusOfTheOrderToCanceled(): void
    {
        $reversal = $this->addReversal(ReversalType::Cancellation, CancellationStatus::REQUESTED, products: [
            new ReversalProduct(orderProductUid: 11, count: 3),
            new ReversalProduct(orderProductUid: 12, count: 1),
        ]);

        $result = $this->subject->change($reversal, CancellationStatus::ACCEPTED, CancellationStatus::REQUESTED);

        self::assertTrue($result->isChanged());
        self::assertSame(OrderChangeType::CANCELLATION_STATUS, $result->reversalStatusChange->orderChange?->type);
        self::assertSame(StatusChangeOutcome::Changed, $result->shippingStatusChange?->outcome);
        self::assertSame(ShippingStatus::CANCELED, $this->fetchShippingStatus(1));
    }

    #[DataProvider('notAllowedChangeDataProvider')]
    #[Test]
    public function changeDoesNothingForAChangeFromAFinalStatus(ReversalType $type, string $fromStatus, string $toStatus): void
    {
        $reversal = $this->addReversal($type, $fromStatus);

        $result = $this->subject->change($reversal, $toStatus, $fromStatus);

        self::assertSame(StatusChangeOutcome::NotAllowed, $result->reversalStatusChange->outcome);
        self::assertSame($fromStatus, $this->fetchReversalStatus($reversal->uid));
        self::assertSame([], $this->fetchOrderChanges());
    }

    /**
     * @return iterable<string, array{ReversalType, string, string}>
     */
    public static function notAllowedChangeDataProvider(): iterable
    {
        yield 'accepted cancellation' => [ReversalType::Cancellation, CancellationStatus::ACCEPTED, CancellationStatus::REJECTED];
        yield 'rejected cancellation' => [ReversalType::Cancellation, CancellationStatus::REJECTED, CancellationStatus::ACCEPTED];
        yield 'accepted return' => [ReversalType::Return, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED];
        yield 'rejected return' => [ReversalType::Return, ReturnStatus::REJECTED, ReturnStatus::REQUESTED];
    }

    #[Test]
    public function changeDoesNothingIfTheStatusIsNotRegisteredForTheType(): void
    {
        $reversal = $this->addReversal(ReversalType::Cancellation, CancellationStatus::REQUESTED);

        $result = $this->subject->change($reversal, ReturnStatus::RECEIVED, CancellationStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::UnknownStatus, $result->reversalStatusChange->outcome);
        self::assertSame(CancellationStatus::REQUESTED, $this->fetchReversalStatus($reversal->uid));
    }

    #[Test]
    public function changeDoesNothingIfTheStatusIsNotChanged(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::REQUESTED);

        $result = $this->subject->change($reversal, ReturnStatus::REQUESTED, ReturnStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::Unchanged, $result->reversalStatusChange->outcome);
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[Test]
    public function changeDoesNothingIfTheCancellationOrReturnHasNotTheExpectedStatusAnymore(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::RECEIVED);

        $result = $this->subject->change($reversal, ReturnStatus::ACCEPTED, ReturnStatus::REQUESTED);

        self::assertSame(StatusChangeOutcome::Stale, $result->reversalStatusChange->outcome);
        self::assertSame(ReturnStatus::RECEIVED, $result->reversalStatusChange->storedStatus);
        self::assertSame(ReturnStatus::RECEIVED, $this->fetchReversalStatus($reversal->uid));
    }

    #[Test]
    public function changeThrowsExceptionForACancellationOrReturnWhichIsNotStored(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The status can only be changed for stored cancellations and returns.', 1796400010));

        $this->subject->change(
            new Reversal(orderItemUid: 1, type: ReversalType::Return, status: ReturnStatus::REQUESTED),
            ReturnStatus::RECEIVED,
            ReturnStatus::REQUESTED
        );
    }

    #[Test]
    public function changeDispatchesTheBeforeAndTheAfterEventWithTheCancellationOrReturn(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::REQUESTED);
        /** @var ArrayObject<int, object> $events */
        $events = new ArrayObject();
        $listener = static function (object $event) use ($events): void {
            $events->append($event);
        };
        $this->addEventListener(BeforeReversalStatusChangeEvent::class, $listener, 'before');
        $this->addEventListener(AfterReversalStatusChangeEvent::class, $listener, 'after');

        $this->subject->change($reversal, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED, context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync'));

        self::assertCount(2, $events);
        [$beforeEvent, $afterEvent] = $events->getArrayCopy();
        self::assertInstanceOf(BeforeReversalStatusChangeEvent::class, $beforeEvent);
        self::assertSame($reversal, $beforeEvent->getReversalWithStoredStatus());
        self::assertSame(ReturnStatus::REQUESTED, $beforeEvent->getFromStatus());
        self::assertSame(ReturnStatus::RECEIVED, $beforeEvent->getToStatus());
        self::assertSame(OrderChangeSource::Api, $beforeEvent->getSource());
        self::assertSame('erp_sync', $beforeEvent->getInitiator());
        self::assertSame(0, $beforeEvent->getBackendUserUid());
        self::assertInstanceOf(AfterReversalStatusChangeEvent::class, $afterEvent);
        self::assertSame(ReturnStatus::RECEIVED, $afterEvent->getReversalWithNewStatus()->status, 'The return has the new status already.');
        self::assertNotNull($afterEvent->getReversalWithNewStatus()->receivedDate);
        self::assertSame($reversal->products, $afterEvent->getReversalWithNewStatus()->products);
        self::assertSame(ReturnStatus::REQUESTED, $afterEvent->getFromStatus());
        self::assertSame(ReturnStatus::RECEIVED, $afterEvent->getToStatus());
        self::assertSame('reversal:' . $reversal->uid, $afterEvent->getOrderChange()->subject);
    }

    #[Test]
    public function aVetoOfABeforeEventListenerPreventsTheChange(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::RECEIVED);
        $this->addEventListener(
            BeforeReversalStatusChangeEvent::class,
            static function (BeforeReversalStatusChangeEvent $event): void {
                $event->veto('Check the condition of the products first.');
            }
        );

        $result = $this->subject->change($reversal, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

        self::assertSame(StatusChangeOutcome::Vetoed, $result->reversalStatusChange->outcome);
        self::assertSame('Check the condition of the products first.', $result->reversalStatusChange->vetoReason);
        self::assertSame(ReturnStatus::RECEIVED, $this->fetchReversalStatus($reversal->uid));
        self::assertSame([], $this->fetchOrderChanges());
    }

    #[Test]
    public function errorsOfAfterEventListenersAreReturnedAndTheStatusIsChangedAnyway(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::RECEIVED);
        $this->addEventListener(
            AfterReversalStatusChangeEvent::class,
            static function (AfterReversalStatusChangeEvent $event): void {
                $event->addError('The products could not be restocked.');
            }
        );

        $result = $this->subject->change($reversal, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

        self::assertTrue($result->isChanged());
        self::assertSame(['The products could not be restocked.'], $result->reversalStatusChange->errors);
        self::assertSame(ReturnStatus::ACCEPTED, $this->fetchReversalStatus($reversal->uid));
    }

    /**
     * @param null|list<ReversalProduct> $products
     */
    private function addReversal(ReversalType $type, string $status, ?DateTimeImmutable $receivedDate = null, ?array $products = null): Reversal
    {
        return $this->findReversal($this->createReversalRepository()->add(new Reversal(
            orderItemUid: 1,
            type: $type,
            status: $status,
            products: $products ?? [new ReversalProduct(orderProductUid: 11, count: 1)],
            receivedDate: $receivedDate,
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

    private function addEventListener(string $eventClass, Closure $listener, string $name = 'listener'): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . $name . '--' . md5($eventClass);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener($eventClass, $identifier);
    }

    private function fetchReversalStatus(int $reversalUid): mixed
    {
        return $this->fetchStatus(self::REVERSAL_TABLE_NAME, $reversalUid);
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
