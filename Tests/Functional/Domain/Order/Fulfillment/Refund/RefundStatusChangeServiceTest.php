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
use Extcode\Cart\Domain\Order\Fulfillment\Refund\OrderPaymentStatusUpdater;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatusChangeResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatusChangeService;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Event\Order\AfterRefundStatusChangeEvent;
use Extcode\Cart\Event\Order\BeforeRefundStatusChangeEvent;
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

#[CoversClass(RefundStatusChangeService::class)]
#[CoversClass(RefundStatusChangeResult::class)]
#[CoversClass(OrderPaymentStatusUpdater::class)]
#[CoversClass(BeforeRefundStatusChangeEvent::class)]
#[CoversClass(AfterRefundStatusChangeEvent::class)]
final class RefundStatusChangeServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const ORDER_PAYMENT_TABLE_NAME = 'tx_cart_domain_model_order_payment';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private RefundStatusChangeService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderForRefunds.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable('2026-12-05 10:30:00'))
        );

        $subject = $this->get(RefundStatusChangeService::class);
        self::assertInstanceOf(RefundStatusChangeService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function refundingAPendingRefundDerivesThePaymentStatus(): void
    {
        $refund = $this->addRefund(RefundStatus::PENDING, 10.00);

        $result = $this->subject->change($refund, RefundStatus::REFUNDED, RefundStatus::PENDING, context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync'));

        self::assertTrue($result->isChanged());
        self::assertSame(RefundStatus::REFUNDED, $this->findRefund($refund->uid)->status);
        self::assertSame(StatusChangeOutcome::Changed, $result->paymentStatusChange?->outcome);
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $this->fetchPaymentStatus());
    }

    #[Test]
    public function theLastRefundOfThePaidAmountDerivesThePaymentStatusRefunded(): void
    {
        $this->addRefund(RefundStatus::REFUNDED, 80.00);
        $this->setPaymentStatus(PaymentStatus::PARTIALLY_REFUNDED);
        $refund = $this->addRefund(RefundStatus::PENDING, 6.79);

        $this->subject->change($refund, RefundStatus::REFUNDED, RefundStatus::PENDING);

        self::assertSame(PaymentStatus::REFUNDED, $this->fetchPaymentStatus());
    }

    #[Test]
    public function aFailedRefundDoesNotChangeThePaymentStatus(): void
    {
        $refund = $this->addRefund(RefundStatus::PENDING, 10.00);

        $result = $this->subject->change($refund, RefundStatus::FAILED, RefundStatus::PENDING);

        self::assertTrue($result->isChanged());
        self::assertNull($result->paymentStatusChange);
        self::assertSame(PaymentStatus::PAID, $this->fetchPaymentStatus());
    }

    #[Test]
    public function aRefundedOrFailedRefundCanNotBeChangedAnymore(): void
    {
        $refund = $this->addRefund(RefundStatus::REFUNDED, 10.00);

        self::assertSame(
            StatusChangeOutcome::NotAllowed,
            $this->subject->change($refund, RefundStatus::FAILED, RefundStatus::REFUNDED)->refundStatusChange->outcome
        );
        self::assertSame(
            StatusChangeOutcome::NotAllowed,
            $this->subject->change($refund, RefundStatus::PENDING, RefundStatus::FAILED)->refundStatusChange->outcome
        );
    }

    #[Test]
    public function changeDoesNothingForAnUnknownOrUnchangedStatus(): void
    {
        $refund = $this->addRefund(RefundStatus::PENDING, 10.00);

        self::assertSame(StatusChangeOutcome::UnknownStatus, $this->subject->change($refund, 'paid_out', RefundStatus::PENDING)->refundStatusChange->outcome);
        self::assertSame(StatusChangeOutcome::Unchanged, $this->subject->change($refund, RefundStatus::PENDING, RefundStatus::PENDING)->refundStatusChange->outcome);
    }

    #[Test]
    public function changeDoesNothingIfTheRefundHasNotTheExpectedStatusAnymore(): void
    {
        $refund = $this->addRefund(RefundStatus::FAILED, 10.00);

        $result = $this->subject->change($refund, RefundStatus::REFUNDED, RefundStatus::PENDING);

        self::assertSame(StatusChangeOutcome::Stale, $result->refundStatusChange->outcome);
        self::assertSame(RefundStatus::FAILED, $this->findRefund($refund->uid)->status);
    }

    #[Test]
    public function aVetoOfABeforeEventListenerPreventsTheChange(): void
    {
        $refund = $this->addRefund(RefundStatus::PENDING, 10.00);
        $this->addEventListener(BeforeRefundStatusChangeEvent::class, static function (BeforeRefundStatusChangeEvent $event): void {
            $event->veto('The payment provider did not confirm the refund yet.');
        });

        $result = $this->subject->change($refund, RefundStatus::REFUNDED, RefundStatus::PENDING);

        self::assertSame(StatusChangeOutcome::Vetoed, $result->refundStatusChange->outcome);
        self::assertSame('The payment provider did not confirm the refund yet.', $result->refundStatusChange->vetoReason);
        self::assertSame(RefundStatus::PENDING, $this->findRefund($refund->uid)->status);
    }

    #[Test]
    public function changeThrowsAnExceptionForARefundWhichIsNotStored(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The status can only be changed for stored refunds.', 1796600010));

        $this->subject->change(new Refund(1, RefundStatus::PENDING), RefundStatus::REFUNDED, RefundStatus::PENDING);
    }

    private function addRefund(string $status, float $gross): Refund
    {
        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);
        $tax = round($gross - $gross / 1.19, 2);

        return $this->findRefund($refundRepository->add(new Refund(
            orderItemUid: 1,
            status: $status,
            lines: [new RefundLine(RefundLineType::Free, $gross, round($gross - $tax, 2), $tax, 1, 'Goodwill')],
        )));
    }

    private function findRefund(int $refundUid): Refund
    {
        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);
        $refund = $refundRepository->findByUid($refundUid);
        self::assertInstanceOf(Refund::class, $refund);

        return $refund;
    }

    private function addEventListener(string $eventClass, Closure $listener): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . md5($eventClass);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener($eventClass, $identifier);
    }

    private function setPaymentStatus(string $status): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::ORDER_PAYMENT_TABLE_NAME)
            ->update(self::ORDER_PAYMENT_TABLE_NAME, ['status' => $status], ['uid' => 1])
        ;
    }

    private function fetchPaymentStatus(): mixed
    {
        $row = $this->getConnectionPool()->getConnectionForTable(self::ORDER_PAYMENT_TABLE_NAME)
            ->select(['status'], self::ORDER_PAYMENT_TABLE_NAME, ['uid' => 1])
            ->fetchAssociative()
        ;

        return is_array($row) ? $row['status'] : null;
    }
}
