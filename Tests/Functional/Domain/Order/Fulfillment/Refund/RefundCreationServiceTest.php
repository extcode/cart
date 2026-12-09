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
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundCreationOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundCreationResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundableOrder;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundableOrderLoader;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Event\Order\AfterRefundCreationEvent;
use Extcode\Cart\Event\Order\BeforeRefundCreationEvent;
use Extcode\Cart\Tests\Functional\Domain\Order\History\OrderChangeContextTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * See Tests/Functional/Domain/Order/Fulfillment/Fixtures/OrderForRefunds.php
 * for the amounts of the order.
 */
#[CoversClass(RefundCreationService::class)]
#[CoversClass(RefundCreationResult::class)]
#[CoversClass(RefundableOrderLoader::class)]
#[CoversClass(RefundableOrder::class)]
#[CoversClass(BeforeRefundCreationEvent::class)]
#[CoversClass(AfterRefundCreationEvent::class)]
final class RefundCreationServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const NOW = '2026-12-05 10:30:00';

    private const ORDER_CHANGE_TABLE_NAME = 'tx_cart_domain_model_order_change';

    private const ORDER_PAYMENT_TABLE_NAME = 'tx_cart_domain_model_order_payment';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private RefundCreationService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderForRefunds.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable(self::NOW))
        );

        $subject = $this->get(RefundCreationService::class);
        self::assertInstanceOf(RefundCreationService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function createStoresThePendingRefundAndWritesItToTheOrderHistory(): void
    {
        $this->acceptReturnOfBooks(1);

        $result = $this->subject->create(self::createRefundOfOneBook(RefundStatus::PENDING), context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync'));

        self::assertTrue($result->isCreated());
        self::assertInstanceOf(Refund::class, $result->refund);
        self::assertSame(19.26, $result->refund->getGross());
        self::assertNull($result->paymentStatusChange, 'A pending refund does not change the payment status.');
        self::assertSame(PaymentStatus::PAID, $this->fetchPaymentStatus());
        self::assertSame(
            [
                [
                    'item' => 1,
                    'type' => OrderChangeType::REFUND_STATUS,
                    'subject' => 'refund:' . $result->refund->uid,
                    'old_value' => '',
                    'new_value' => RefundStatus::PENDING,
                    'data' => '{"products":[{"orderProduct":11,"count":1}],"gross":19.26}',
                    'source' => 'api',
                    'initiator' => 'erp_sync',
                ],
            ],
            $this->fetchOrderChanges()
        );
    }

    #[Test]
    public function aRefundedRefundDerivesThePaymentStatusPartiallyRefunded(): void
    {
        $this->acceptReturnOfBooks(1);

        $result = $this->subject->create(self::createRefundOfOneBook(RefundStatus::REFUNDED));

        self::assertTrue($result->isCreated());
        self::assertTrue($result->paymentStatusChange?->isChanged());
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $this->fetchPaymentStatus());
    }

    #[Test]
    public function refundingThePaidAmountDerivesThePaymentStatusRefunded(): void
    {
        $result = $this->subject->create(new Refund(
            orderItemUid: 1,
            status: RefundStatus::REFUNDED,
            lines: [new RefundLine(RefundLineType::Free, 86.79, 72.93, 13.86, 1, 'Goodwill')],
        ));

        self::assertTrue($result->isCreated());
        self::assertSame(PaymentStatus::REFUNDED, $this->fetchPaymentStatus());
    }

    #[Test]
    public function createRefusesARefundWhichExceedsThePaidAmountAlsoWithOverrideReason(): void
    {
        $this->subject->create(new Refund(1, RefundStatus::REFUNDED, [new RefundLine(RefundLineType::Free, 80.00, 67.23, 12.77, 1, 'Goodwill')]));

        $result = $this->subject->create(
            new Refund(1, RefundStatus::PENDING, [new RefundLine(RefundLineType::Free, 6.80, 5.71, 1.09, 1, 'Goodwill')], overrideReason: 'agreed'),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );

        self::assertSame(RefundCreationOutcome::PaidAmountExceeded, $result->outcome);
        self::assertCount(1, $this->fetchRefunds());
    }

    #[Test]
    public function aFailedRefundDoesNotCountForThePaidAmount(): void
    {
        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);
        $refundRepository->add(new Refund(1, RefundStatus::FAILED, [new RefundLine(RefundLineType::Free, 86.79, 72.93, 13.86, 1, 'Goodwill')]));

        $result = $this->subject->create(new Refund(1, RefundStatus::PENDING, [new RefundLine(RefundLineType::Free, 86.79, 72.93, 13.86, 1, 'Goodwill')]));

        self::assertTrue($result->isCreated());
    }

    #[Test]
    public function createRefusesMoreCountsThanAreCanceledAndReturned(): void
    {
        $this->acceptReturnOfBooks(1);

        $result = $this->subject->create(new Refund(1, RefundStatus::PENDING, [
            new RefundLine(RefundLineType::Product, 42.80, 40.00, 2.80, 2, 'Book', 2, orderProductUid: 11),
        ]));

        self::assertSame(RefundCreationOutcome::CountExceeded, $result->outcome);
        self::assertSame([11], $result->exceededOrderProductUids);
        self::assertSame([], $this->fetchRefunds());
    }

    #[Test]
    public function createRefusesProductLinesWhichExceedTheValueOfTheProduct(): void
    {
        $this->acceptReturnOfBooks(2);

        $result = $this->subject->create(new Refund(1, RefundStatus::PENDING, [
            new RefundLine(RefundLineType::Product, 50.00, 46.73, 3.27, 2, 'Book', 2, orderProductUid: 11),
        ]));

        self::assertSame(RefundCreationOutcome::AmountExceeded, $result->outcome);
        self::assertSame([11], $result->exceededOrderProductUids);
    }

    #[Test]
    public function anEditorOverridesTheCheckOfTheCountsWithAReason(): void
    {
        $result = $this->subject->create(
            new Refund(1, RefundStatus::PENDING, [new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 2, 'Book', 1, orderProductUid: 11)], overrideReason: 'Broken on arrival, the customer keeps it'),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );

        self::assertTrue($result->isCreated());
        self::assertSame([11], $result->exceededOrderProductUids);
        self::assertSame('Broken on arrival, the customer keeps it', $result->refund?->overrideReason);
    }

    #[Test]
    public function theOverrideReasonIsOnlyStoredIfSomethingWasOverridden(): void
    {
        $this->acceptReturnOfBooks(1);

        $result = $this->subject->create(
            self::createRefundOfOneBook(RefundStatus::PENDING)->withOverrideReason('not needed'),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );

        self::assertSame('', $result->refund?->overrideReason);
    }

    #[Test]
    public function theFrontendCanNotOverrideAVeto(): void
    {
        $this->acceptReturnOfBooks(1);
        $this->addEventListener(BeforeRefundCreationEvent::class, static function (BeforeRefundCreationEvent $event): void {
            $event->veto('The payment provider refunds itself.');
        });

        $result = $this->subject->create(
            self::createRefundOfOneBook(RefundStatus::PENDING)->withOverrideReason('please'),
            context: $this->createOrderChangeContext(OrderChangeSource::Frontend)
        );

        self::assertSame(RefundCreationOutcome::Vetoed, $result->outcome);
        self::assertSame('The payment provider refunds itself.', $result->vetoReason);
    }

    #[Test]
    public function anEditorOverridesAVetoAndBothReasonsAreWrittenToTheOrderHistory(): void
    {
        $this->acceptReturnOfBooks(1);
        $this->addEventListener(BeforeRefundCreationEvent::class, static function (BeforeRefundCreationEvent $event): void {
            $event->veto('The payment provider refunds itself.');
        });

        $result = $this->subject->create(
            self::createRefundOfOneBook(RefundStatus::PENDING)->withOverrideReason('Refunded by bank transfer'),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );

        self::assertTrue($result->isCreated());
        $data = $this->fetchOrderChanges()[0]['data'] ?? null;
        self::assertIsString($data);
        self::assertStringContainsString(
            '"vetoReason":"The payment provider refunds itself.","overrideReason":"Refunded by bank transfer"',
            $data
        );
    }

    #[Test]
    public function errorsOfAfterEventListenersAreReturnedAndTheRefundIsCreatedAnyway(): void
    {
        $this->acceptReturnOfBooks(1);
        $this->addEventListener(AfterRefundCreationEvent::class, static function (AfterRefundCreationEvent $event): void {
            $event->addError('The credit note could not be sent.');
        });

        $result = $this->subject->create(self::createRefundOfOneBook(RefundStatus::PENDING));

        self::assertTrue($result->isCreated());
        self::assertSame(['The credit note could not be sent.'], $result->errors);
    }

    #[Test]
    public function anUnpaidOrderIsNotRefundedWithoutTheSiteSetting(): void
    {
        $result = $this->subject->create(new Refund(2, RefundStatus::PENDING, [new RefundLine(RefundLineType::Free, 1.00, 0.93, 0.07, 3, 'Goodwill')]));

        self::assertSame(RefundCreationOutcome::NotPaid, $result->outcome);
    }

    #[Test]
    public function anUnpaidOrderIsRefundedWithTheSiteSettingAndKeepsItsPaymentStatus(): void
    {
        self::createSite(['extcode' => ['cart' => ['refund' => ['unpaidOrders' => true]]]]);

        $result = $this->subject->create(new Refund(2, RefundStatus::REFUNDED, [new RefundLine(RefundLineType::Free, 1.00, 0.93, 0.07, 3, 'Goodwill')]));

        self::assertTrue($result->isCreated());
        self::assertNull($result->paymentStatusChange);
        self::assertSame(PaymentStatus::OPEN, $this->fetchPaymentStatus(2));
    }

    #[Test]
    public function createThrowsAnExceptionForALineOfAnotherOrder(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The ordered product 21 does not belong to the order item 1.', 1796600007));

        $this->subject->create(new Refund(1, RefundStatus::PENDING, [new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 3, 'Book', 1, orderProductUid: 21)]));
    }

    #[Test]
    public function createThrowsAnExceptionForAFailedRefund(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('A refund can not be created with the status "failed".', 1796600004));

        $this->subject->create(new Refund(1, RefundStatus::FAILED, [new RefundLine(RefundLineType::Free, 1.00, 0.84, 0.16, 1, 'Goodwill')]));
    }

    #[Test]
    public function createThrowsAnExceptionForARefundWithoutLines(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('A refund needs at least one line.', 1796600005));

        $this->subject->create(new Refund(1, RefundStatus::PENDING));
    }

    /**
     * One book of 21.40 with its share of the coupon of 2.14.
     */
    private static function createRefundOfOneBook(string $status): Refund
    {
        return new Refund(
            orderItemUid: 1,
            status: $status,
            lines: [
                new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 2, 'Book', 1, orderProductUid: 11),
                new RefundLine(RefundLineType::Discount, -2.14, -2.00, -0.14, 2, 'Coupon 10 %', orderDiscountUid: 5),
            ],
        );
    }

    private function acceptReturnOfBooks(int $count): void
    {
        $reversalRepository = $this->get(ReversalRepository::class);
        self::assertInstanceOf(ReversalRepository::class, $reversalRepository);
        $reversalRepository->add(new Reversal(1, ReversalType::Return, ReturnStatus::ACCEPTED, [new ReversalProduct(orderProductUid: 11, count: $count)]));
    }

    /**
     * The site of the shop root page 101 with the storage page 105 of the orders.
     *
     * @param array<string, mixed> $settings
     */
    private static function createSite(array $settings): void
    {
        $siteWriter = GeneralUtility::makeInstance(SiteWriter::class);
        $siteWriter->createNewBasicSite('main', 101, 'https://example.com/', ['extcode/cart-fulfillment']);
        $siteWriter->writeSettings('main', $settings);
        // reads the sites without cache, as the site of the previous test is cached
        GeneralUtility::makeInstance(SiteFinder::class)->getAllSites(false);
    }

    private function addEventListener(string $eventClass, Closure $listener): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . md5($eventClass);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener($eventClass, $identifier);
    }

    private function fetchPaymentStatus(int $paymentUid = 1): mixed
    {
        $row = $this->getConnectionPool()->getConnectionForTable(self::ORDER_PAYMENT_TABLE_NAME)
            ->select(['status'], self::ORDER_PAYMENT_TABLE_NAME, ['uid' => $paymentUid])
            ->fetchAssociative()
        ;

        return is_array($row) ? $row['status'] : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchRefunds(): array
    {
        return $this->getConnectionPool()->getConnectionForTable('tx_cart_domain_model_order_refund')
            ->select(['uid'], 'tx_cart_domain_model_order_refund')
            ->fetchAllAssociative()
        ;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchOrderChanges(): array
    {
        return $this->getConnectionPool()->getConnectionForTable(self::ORDER_CHANGE_TABLE_NAME)
            ->select(
                ['item', 'type', 'subject', 'old_value', 'new_value', 'data', 'source', 'initiator'],
                self::ORDER_CHANGE_TABLE_NAME,
                ['type' => OrderChangeType::REFUND_STATUS],
                [],
                ['uid' => 'ASC']
            )
            ->fetchAllAssociative()
        ;
    }
}
