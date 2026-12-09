<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\ReportedRefundOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\ReportedRefundService;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Tests\Functional\Domain\Order\History\OrderChangeContextTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ReportedRefundService::class)]
final class ReportedRefundServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const ORDER_PAYMENT_TABLE_NAME = 'tx_cart_domain_model_order_payment';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'features' => [
                FulfillmentFeatureToggle::NAME => true,
            ],
        ],
    ];

    private ReportedRefundService $subject;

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

        $subject = $this->get(ReportedRefundService::class);
        self::assertInstanceOf(ReportedRefundService::class, $subject);
        $this->subject = $subject;

        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);
        $this->refundRepository = $refundRepository;
    }

    #[Test]
    public function aRefundMadeAtTheProviderIsStoredAsRefundedWithFreeLinesPerTaxClass(): void
    {
        $result = $this->subject->report(1, 20.00, 'PAYPAL-REFUND-1', 'Refund in the PayPal dashboard', context: $this->createOrderChangeContext(OrderChangeSource::Api, 'cart_paypal'));

        self::assertSame(ReportedRefundOutcome::Created, $result->outcome);
        $refunds = $this->refundRepository->findByOrderItem(1);
        self::assertCount(1, $refunds);
        self::assertSame(RefundStatus::REFUNDED, $refunds[0]->status);
        self::assertSame('PAYPAL-REFUND-1', $refunds[0]->transactionId);
        self::assertSame(20.00, $refunds[0]->getGross());
        self::assertEquals(
            [
                // weighted by the products, shipping and payment of the order: 52.84 in 19 % and 42.80 in 7 %
                new RefundLine(RefundLineType::Free, 11.05, 9.29, 1.76, 1, 'Refund in the PayPal dashboard', uid: $refunds[0]->lines[0]->uid),
                new RefundLine(RefundLineType::Free, 8.95, 8.36, 0.59, 2, 'Refund in the PayPal dashboard', uid: $refunds[0]->lines[1]->uid),
            ],
            $refunds[0]->lines
        );
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $this->fetchPaymentStatus());

        $creation = $this->findOrderChanges()[0];
        self::assertSame(RefundStatus::REFUNDED, $creation->newValue);
        self::assertSame(OrderChangeSource::Api, $creation->source);
        self::assertSame('cart_paypal', $creation->initiator);
        self::assertEquals(['gross' => 20.0, 'reported' => true], $creation->data);
    }

    #[Test]
    public function aNotificationSentTwiceStoresTheRefundOnce(): void
    {
        $this->subject->report(1, 20.00, 'PAYPAL-REFUND-1');

        $result = $this->subject->report(1, 20.00, 'PAYPAL-REFUND-1');

        self::assertSame(ReportedRefundOutcome::AlreadyStored, $result->outcome);
        self::assertCount(1, $this->refundRepository->findByOrderItem(1));
        self::assertCount(1, $this->findOrderChanges());
    }

    #[Test]
    public function aPendingRefundExecutedAtTheProviderIsConfirmed(): void
    {
        $refundUid = $this->refundRepository->add(new Refund(
            orderItemUid: 1,
            status: RefundStatus::PENDING,
            lines: [new RefundLine(RefundLineType::Product, 21.40, 20.00, 1.40, 2, 'Book', 1, orderProductUid: 11)],
            transactionId: 'PAYPAL-REFUND-1',
        ));

        $result = $this->subject->report(1, 21.40, 'PAYPAL-REFUND-1', context: $this->createOrderChangeContext(OrderChangeSource::Api));

        self::assertSame(ReportedRefundOutcome::Confirmed, $result->outcome);
        self::assertCount(1, $this->refundRepository->findByOrderItem(1));
        self::assertSame(RefundStatus::REFUNDED, $this->refundRepository->findByUid($refundUid)?->status);
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $this->fetchPaymentStatus());
    }

    #[Test]
    public function theReportedRefundIsStoredEvenIfItExceedsThePaidAmount(): void
    {
        $result = $this->subject->report(1, 100.00, 'PAYPAL-REFUND-1');

        self::assertSame(ReportedRefundOutcome::Created, $result->outcome);
        self::assertEquals(['gross' => 100.0, 'reported' => true, 'paidAmountExceeded' => true], $this->findOrderChanges()[0]->data);
        self::assertSame(PaymentStatus::REFUNDED, $this->fetchPaymentStatus());
    }

    #[Test]
    public function anOrderWithOneTaxClassGetsOneLine(): void
    {
        $this->subject->report(2, 5.00, 'PAYPAL-REFUND-1');

        self::assertEquals(
            [new RefundLine(RefundLineType::Free, 5.00, 4.67, 0.33, 3, uid: $this->refundRepository->findByOrderItem(2)[0]->lines[0]->uid)],
            $this->refundRepository->findByOrderItem(2)[0]->lines
        );
    }

    #[Test]
    public function withoutTheFeatureToggleNothingIsStored(): void
    {
        $typo3ConfVars = $GLOBALS['TYPO3_CONF_VARS'];
        self::assertIsArray($typo3ConfVars);
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath($typo3ConfVars, ['SYS', 'features', FulfillmentFeatureToggle::NAME], false);

        self::assertSame(ReportedRefundOutcome::Disabled, $this->subject->report(1, 20.00, 'PAYPAL-REFUND-1')->outcome);
        self::assertSame([], $this->refundRepository->findByOrderItem(1));
    }

    #[Test]
    public function aReportedRefundNeedsTheTransactionId(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('A reported refund needs the transaction id of the provider.', 1796900002));

        $this->subject->report(1, 20.00, ' ');
    }

    /**
     * @return list<OrderChange> oldest first
     */
    private function findOrderChanges(): array
    {
        $orderChangeRepository = $this->get(OrderChangeRepository::class);
        self::assertInstanceOf(OrderChangeRepository::class, $orderChangeRepository);

        return array_values(array_filter(
            array_reverse($orderChangeRepository->findByOrderItem(1)),
            static fn (OrderChange $orderChange): bool => $orderChange->type === OrderChangeType::REFUND_STATUS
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
}
