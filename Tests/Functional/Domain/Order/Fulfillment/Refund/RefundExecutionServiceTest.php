<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Closure;
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\ProviderRefundResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundExecutionOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundExecutionService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Repository\Order\ItemRepository;
use Extcode\Cart\Event\Order\ExecuteRefundEvent;
use Extcode\Cart\Tests\Functional\Domain\Order\History\OrderChangeContextTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(RefundExecutionService::class)]
final class RefundExecutionServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const ORDER_PAYMENT_TABLE_NAME = 'tx_cart_domain_model_order_payment';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private RefundExecutionService $subject;

    private RefundRepository $refundRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderForRefunds.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable('2026-12-07 10:30:00'))
        );

        $subject = $this->get(RefundExecutionService::class);
        self::assertInstanceOf(RefundExecutionService::class, $subject);
        $this->subject = $subject;

        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);
        $this->refundRepository = $refundRepository;
    }

    #[Test]
    public function theProviderReceivesTheGrossOfTheRefundAndARefundedRefundIsRefunded(): void
    {
        $refund = $this->storeRefund(RefundStatus::PENDING);
        $amounts = [];
        $this->addEventListener(static function (ExecuteRefundEvent $event) use (&$amounts): void {
            if ($event->getRefundProvider() === 'paypal') {
                $amounts[] = $event->getAmount();
                $event->setResult(ProviderRefundResult::refunded('PAYPAL-REFUND-1'));
            }
        });

        $result = $this->subject->execute($refund, $this->getOrderItem(), 'paypal', context: $this->createOrderChangeContext(OrderChangeSource::Backend, 'cart_paypal'));

        self::assertSame(RefundExecutionOutcome::Refunded, $result->outcome);
        self::assertSame([16.36], $amounts, 'The gross of the refund including the negative line of the return costs.');
        $storedRefund = $this->refundRepository->findByUid($refund->uid);
        self::assertSame(RefundStatus::REFUNDED, $storedRefund?->status);
        self::assertSame('PAYPAL-REFUND-1', $storedRefund->transactionId);
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $this->fetchPaymentStatus());
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $result->refundStatusChange?->paymentStatusChange?->orderChange?->newValue);

        $execution = $this->findOrderChanges(OrderChangeType::REFUND_EXECUTION);
        self::assertCount(1, $execution);
        self::assertSame('refunded', $execution[0]->newValue);
        self::assertSame('refund:' . $refund->uid, $execution[0]->subject);
        self::assertSame(['refundProvider' => 'paypal', 'transactionId' => 'PAYPAL-REFUND-1', 'gross' => 16.36], $execution[0]->data);
    }

    #[Test]
    public function aFailedRefundStaysPendingAndCanBeExecutedAgain(): void
    {
        $refund = $this->storeRefund(RefundStatus::PENDING);
        $results = [ProviderRefundResult::failed('Insufficient funds'), ProviderRefundResult::refunded('PAYPAL-REFUND-2')];
        $this->addEventListener(static function (ExecuteRefundEvent $event) use (&$results): void {
            $event->setResult(array_shift($results) ?? self::fail('The provider was asked too often.'));
        });

        $failed = $this->subject->execute($refund, $this->getOrderItem(), 'paypal');

        self::assertSame(RefundExecutionOutcome::Failed, $failed->outcome);
        self::assertSame('Insufficient funds', $failed->reason);
        self::assertSame(RefundStatus::PENDING, $this->refundRepository->findByUid($refund->uid)?->status);
        self::assertSame(PaymentStatus::PAID, $this->fetchPaymentStatus());
        self::assertSame(['refundProvider' => 'paypal', 'reason' => 'Insufficient funds', 'gross' => 16.36], $this->findOrderChanges(OrderChangeType::REFUND_EXECUTION)[0]->data);

        $refunded = $this->subject->execute($refund, $this->getOrderItem(), 'paypal');

        self::assertSame(RefundExecutionOutcome::Refunded, $refunded->outcome);
        self::assertSame(RefundStatus::REFUNDED, $this->refundRepository->findByUid($refund->uid)?->status);
    }

    #[Test]
    public function aRefundAcceptedByTheProviderStaysPendingAndIsNotExecutedAgain(): void
    {
        $refund = $this->storeRefund(RefundStatus::PENDING);
        $executions = 0;
        $this->addEventListener(static function (ExecuteRefundEvent $event) use (&$executions): void {
            $executions++;
            $event->setResult(ProviderRefundResult::pending('PAYPAL-REFUND-3'));
        });

        $pending = $this->subject->execute($refund, $this->getOrderItem(), 'paypal');
        $again = $this->subject->execute($refund, $this->getOrderItem(), 'paypal');

        self::assertSame(RefundExecutionOutcome::Pending, $pending->outcome);
        self::assertSame(RefundExecutionOutcome::AlreadyExecuted, $again->outcome);
        self::assertSame('PAYPAL-REFUND-3', $again->transactionId);
        self::assertSame(1, $executions, 'The money is not paid back twice.');
        $storedRefund = $this->refundRepository->findByUid($refund->uid);
        self::assertSame(RefundStatus::PENDING, $storedRefund?->status);
        self::assertSame('PAYPAL-REFUND-3', $storedRefund->transactionId);
    }

    #[Test]
    public function withoutAListenerOfTheProviderNothingIsExecuted(): void
    {
        $refund = $this->storeRefund(RefundStatus::PENDING);

        $result = $this->subject->execute($refund, $this->getOrderItem(), 'paypal');

        self::assertSame(RefundExecutionOutcome::NotHandled, $result->outcome);
        self::assertSame(RefundStatus::PENDING, $this->refundRepository->findByUid($refund->uid)?->status);
        self::assertSame([], $this->findOrderChanges(OrderChangeType::REFUND_EXECUTION));
    }

    #[Test]
    public function onlyPendingRefundsAreExecuted(): void
    {
        $refund = $this->storeRefund(RefundStatus::REFUNDED);
        $this->addEventListener(static function (): void {
            self::fail('A refunded refund is not executed.');
        });

        self::assertSame(RefundExecutionOutcome::NotPending, $this->subject->execute($refund, $this->getOrderItem(), 'paypal')->outcome);
    }

    #[Test]
    public function aRefundOfAnotherOrderIsNotExecuted(): void
    {
        $refund = $this->storeRefund(RefundStatus::PENDING);
        $orderItem = $this->getItemRepository()->findByUid(2);
        self::assertInstanceOf(Item::class, $orderItem);

        $this->expectExceptionObject(new InvalidArgumentException('Only stored refunds of the order item 2 can be executed.', 1796900001));

        $this->subject->execute($refund, $orderItem, 'paypal');
    }

    /**
     * One book and the return costs, which reduce the amount paid back.
     */
    private function storeRefund(string $status): Refund
    {
        $refund = new Refund(
            orderItemUid: 1,
            status: $status,
            lines: [
                new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 2, 'Book', 1, orderProductUid: 11),
                new RefundLine(RefundLineType::Free, -5.04, -4.24, -0.80, 1, 'Return costs'),
            ],
        );

        return $this->refundRepository->findByUid($this->refundRepository->add($refund)) ?? self::fail('The refund was not stored.');
    }

    private function getOrderItem(): Item
    {
        $orderItem = $this->getItemRepository()->findByUid(1);
        self::assertInstanceOf(Item::class, $orderItem);

        return $orderItem;
    }

    private function getItemRepository(): ItemRepository
    {
        $itemRepository = $this->get(ItemRepository::class);
        self::assertInstanceOf(ItemRepository::class, $itemRepository);

        return $itemRepository;
    }

    /**
     * @return list<OrderChange> oldest first
     */
    private function findOrderChanges(string $type): array
    {
        $orderChangeRepository = $this->get(OrderChangeRepository::class);
        self::assertInstanceOf(OrderChangeRepository::class, $orderChangeRepository);

        return array_values(array_filter(
            array_reverse($orderChangeRepository->findByOrderItem(1)),
            static fn (OrderChange $orderChange): bool => $orderChange->type === $type
        ));
    }

    private function fetchPaymentStatus(): mixed
    {
        $row = $this->getConnectionPool()->getConnectionForTable(self::ORDER_PAYMENT_TABLE_NAME)
            ->select(['status'], self::ORDER_PAYMENT_TABLE_NAME, ['uid' => 1])
            ->fetchAssociative()
        ;

        return is_array($row) ? $row['status'] : null;
    }

    private function addEventListener(Closure $listener): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . md5(ExecuteRefundEvent::class);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener(ExecuteRefundEvent::class, $identifier);
    }
}
