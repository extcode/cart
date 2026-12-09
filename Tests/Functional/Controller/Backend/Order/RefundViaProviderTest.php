<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Closure;
use Codappix\Typo3PhpDatasets\PhpDataSet;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\ProviderRefundResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Event\Order\CollectRefundProvidersEvent;
use Extcode\Cart\Event\Order\ExecuteRefundEvent;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Executes refunds at the payment provider with the forms of the backend
 * module, like a click of an editor does. A listener stands in for the
 * payment extension.
 */
final class RefundViaProviderTest extends AbstractOrderStatusTestCase
{
    private const REFUND_NEW_ROUTE = 'cart_cart_orders.Backend\Order\Refund_new';

    private const REFUND_CREATE_ROUTE = 'cart_cart_orders.Backend\Order\Refund_create';

    private const REFUND_EXECUTE_ROUTE = 'cart_cart_orders.Backend\Order\Refund_execute';

    private const REFUND_TABLE_NAME = 'tx_cart_domain_model_order_refund';

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'features' => [
                FulfillmentFeatureToggle::NAME => true,
            ],
        ],
    ];

    /**
     * @var list<ProviderRefundResult> the answers of the provider, one per execution
     */
    private array $providerResults = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrder(1, PaymentStatus::PAID, ShippingStatus::SHIPPED);
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_taxclass' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'title' => 'reduced', 'value' => '7', 'calc' => '0.07'],
            ],
            'tx_cart_domain_model_order_product' => [
                ['uid' => 11, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'book', 'title' => 'Book', 'count' => 2, 'gross' => '42.80', 'net' => '40.00', 'tax' => '2.80', 'tax_class' => 1, 'shippable' => 1],
            ],
            self::REFUND_TABLE_NAME => [
                ['uid' => 5, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => RefundStatus::PENDING, 'gross' => '10.00', 'net' => '9.35'],
                ['uid' => 6, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => RefundStatus::REFUNDED, 'gross' => '5.00', 'net' => '4.67'],
            ],
        ]);
    }

    #[Test]
    public function withoutAPaymentExtensionNothingIsOffered(): void
    {
        self::assertStringNotContainsString('executeRefund-', (string) self::dispatchShowAction(1)->getBody());
        self::assertStringNotContainsString('name="refundForm[refundProvider]"', self::dispatchNewAction());
    }

    #[Test]
    public function aPendingRefundOffersToExecuteItViaTheProvider(): void
    {
        $this->addRefundProvider();

        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringContainsString('name="executeRefund-5-paypal"', $html);
        self::assertStringContainsString('Refund via PayPal', $html);
        self::assertStringNotContainsString('name="executeRefund-6-paypal"', $html, 'A refunded refund is not executed.');
    }

    #[Test]
    public function theButtonExecutesThePendingRefund(): void
    {
        $this->addRefundProvider(ProviderRefundResult::refunded('PAYPAL-REFUND-1'));

        self::submitForm((string) self::dispatchShowAction(1)->getBody(), 'executeRefund-5-paypal', self::REFUND_EXECUTE_ROUTE, []);

        self::assertSame(RefundStatus::REFUNDED, $this->getStoredStatus(self::REFUND_TABLE_NAME, 5));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('PayPal refunded the refund.', $html);
        self::assertStringContainsString('PAYPAL-REFUND-1', $html);
        self::assertStringNotContainsString('name="executeRefund-5-paypal"', $html);
    }

    #[Test]
    public function aRefusedRefundStaysPendingAndShowsTheReason(): void
    {
        $this->addRefundProvider(ProviderRefundResult::failed('Insufficient funds'));

        self::submitForm((string) self::dispatchShowAction(1)->getBody(), 'executeRefund-5-paypal', self::REFUND_EXECUTE_ROUTE, []);

        self::assertSame(RefundStatus::PENDING, $this->getStoredStatus(self::REFUND_TABLE_NAME, 5));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('PayPal refused the refund: Insufficient funds. The refund stays pending', $html);
        self::assertStringContainsString('name="executeRefund-5-paypal"', $html, 'The refund can be executed again.');
    }

    #[Test]
    public function aRefundCreatedViaTheProviderIsCreatedPendingAndExecuted(): void
    {
        $this->addRefundProvider(ProviderRefundResult::refunded('PAYPAL-REFUND-2'));

        self::submitForm(
            self::dispatchNewAction(),
            'newRefund',
            self::REFUND_CREATE_ROUTE,
            ['refundForm[freeLine][title]' => 'Goodwill', 'refundForm[freeLine][amount]' => '3.00', 'refundForm[status]' => RefundStatus::REFUNDED, 'refundForm[refundProvider]' => 'paypal']
        );

        $refund = $this->getConnectionPool()->getConnectionForTable(self::REFUND_TABLE_NAME)
            ->select(['status', 'transaction_id'], self::REFUND_TABLE_NAME, ['uid' => 7])
            ->fetchAssociative()
        ;
        self::assertSame(['status' => RefundStatus::REFUNDED, 'transaction_id' => 'PAYPAL-REFUND-2'], $refund);
        self::assertStringContainsString('PayPal refunded the refund.', (string) self::dispatchShowAction(1)->getBody());
    }

    #[Test]
    public function aRefundIsNotExecutedViaAProviderWhichDoesNotOfferIt(): void
    {
        $this->addRefundProvider(ProviderRefundResult::refunded('PAYPAL-REFUND-3'));

        self::dispatchRequestWithQueryParameters(
            ['id' => self::ORDER_STORAGE_PID, 'orderItem' => 1, 'refund' => 5, 'refundProvider' => 'stripe'],
            self::REFUND_EXECUTE_ROUTE,
            []
        );

        self::assertSame(RefundStatus::PENDING, $this->getStoredStatus(self::REFUND_TABLE_NAME, 5));
        self::assertStringContainsString('The payment provider "stripe" can not refund this order', (string) self::dispatchShowAction(1)->getBody());
    }

    private function addRefundProvider(ProviderRefundResult ...$providerResults): void
    {
        $this->providerResults = array_values($providerResults);
        $this->addEventListener(CollectRefundProvidersEvent::class, static function (CollectRefundProvidersEvent $event): void {
            $event->addRefundProvider('paypal', 'PayPal');
        });
        $this->addEventListener(ExecuteRefundEvent::class, function (ExecuteRefundEvent $event): void {
            if ($event->getRefundProvider() === 'paypal') {
                $event->setResult(array_shift($this->providerResults) ?? self::fail('The provider was asked too often.'));
            }
        });
    }

    private function addEventListener(string $eventClass, Closure $listener): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . md5($eventClass);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener($eventClass, $identifier);
    }

    private static function dispatchNewAction(): string
    {
        return (string) self::dispatchRequestWithQueryParameters(
            ['id' => self::ORDER_STORAGE_PID, 'orderItem' => 1],
            self::REFUND_NEW_ROUTE
        )->getBody();
    }
}
