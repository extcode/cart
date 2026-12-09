<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\ArrayUtility;

/**
 * Creates refunds and changes their status with the forms of the backend
 * module, like a click of an editor does.
 */
final class RefundTest extends AbstractOrderStatusTestCase
{
    private const REFUND_NEW_ROUTE = 'cart_cart_orders.Backend\Order\Refund_new';

    private const REFUND_CREATE_ROUTE = 'cart_cart_orders.Backend\Order\Refund_create';

    private const REFUND_UPDATE_ROUTE = 'cart_cart_orders.Backend\Order\Refund_update';

    private const REFUND_TABLE_NAME = 'tx_cart_domain_model_order_refund';

    private const REFUND_LINE_TABLE_NAME = 'tx_cart_domain_model_order_refund_line';

    private const ORDER_PAYMENT_TABLE_NAME = 'tx_cart_domain_model_order_payment';

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'features' => [
                FulfillmentFeatureToggle::NAME => true,
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrder(1, PaymentStatus::PAID, ShippingStatus::SHIPPED);
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_taxclass' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'title' => 'reduced', 'value' => '7', 'calc' => '0.07'],
                ['uid' => 2, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'title' => 'normal', 'value' => '19', 'calc' => '0.19'],
            ],
            'tx_cart_domain_model_order_product' => [
                ['uid' => 11, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'book', 'title' => 'Book', 'count' => 2, 'gross' => '42.80', 'net' => '40.00', 'tax' => '2.80', 'tax_class' => 1, 'shippable' => 1],
                ['uid' => 12, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'mug', 'title' => 'Mug', 'count' => 1, 'gross' => '23.80', 'net' => '20.00', 'tax' => '3.80', 'tax_class' => 2, 'shippable' => 1],
            ],
            'tx_cart_domain_model_order_reversal' => [
                ['uid' => 7, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'type' => 'return', 'status' => ReturnStatus::ACCEPTED, 'return_number' => 'R-7', 'products' => 1],
            ],
            'tx_cart_domain_model_order_reversal_product' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'reversal' => 7, 'order_product' => 11, 'count' => 1],
            ],
        ]);
    }

    #[Test]
    public function withoutTheFeatureToggleTheOrderDetailsShowNoRefunds(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'];
        assert(is_array($configuration));
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath($configuration, ['SYS', 'features', FulfillmentFeatureToggle::NAME], false);

        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringNotContainsString('There are no refunds yet.', $html);
        self::assertArrayHasKey(PaymentStatus::REFUNDED, self::getOptionsOfSelect($html, 'status', 'paymentStatus'));
    }

    #[Test]
    public function theOrderDetailsOfferARefundAndHideTheDerivedPaymentStatus(): void
    {
        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringContainsString('There are no refunds yet.', $html);
        self::assertMatchesRegularExpression('/<a class="btn btn-primary" href="[^"]*Refund[^"]*new[^"]*">\s*New refund\s*<\/a>/', $html);
        $paymentStatusOptions = self::getOptionsOfSelect($html, 'status', 'paymentStatus');
        self::assertArrayNotHasKey(PaymentStatus::PARTIALLY_REFUNDED, $paymentStatusOptions);
        self::assertArrayNotHasKey(PaymentStatus::REFUNDED, $paymentStatusOptions);
    }

    #[Test]
    public function theNewPageSuggestsTheLinesOfTheReturnAsGrossAmounts(): void
    {
        $form = self::getContentOfForm(self::dispatchNewAction(), 'newRefund');

        self::assertMatchesRegularExpression('/name="refundForm\[lines\]\[0\]\[type\]" value="product"/', $form);
        self::assertMatchesRegularExpression('/name="refundForm\[lines\]\[0\]\[amount\]" value="21.40"/', $form);
        self::assertMatchesRegularExpression('/name="refundForm\[amountMode\]" value="gross"/', $form);
    }

    #[Test]
    public function theNewPageShowsTheOrderAndPrefillsTheCanceledAndReturnedCountsWhichAreNotRefunded(): void
    {
        $overview = self::getContentOfForm(self::dispatchNewAction(), 'refundCounts');

        self::assertMatchesRegularExpression('/name="countsByOrderProductUid\[11\]" value="1"/', $overview, 'One book is returned.');
        self::assertMatchesRegularExpression('/name="countsByOrderProductUid\[12\]" value="0"/', $overview, 'The mug is neither canceled nor returned.');
    }

    #[Test]
    public function theCountsFormUpdatesTheSuggestion(): void
    {
        $response = self::submitForm(
            self::dispatchNewAction(),
            'refundCounts',
            self::REFUND_NEW_ROUTE,
            ['countsByOrderProductUid[11]' => '0', 'countsByOrderProductUid[12]' => '1']
        );

        $form = self::getContentOfForm((string) $response->getBody(), 'newRefund');
        self::assertMatchesRegularExpression('/name="refundForm\[lines\]\[0\]\[title\]" value="Mug"/', $form);
        self::assertStringNotContainsString('value="Book"', $form);
        self::assertMatchesRegularExpression('/name="refundForm\[reversal\]" value="0"/', $form, 'The mug belongs to no cancellation or return.');
    }

    #[Test]
    public function theNewPageOfANetCartOrderSuggestsNetAmounts(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_cart_domain_model_order_item')
            ->update('tx_cart_domain_model_order_item', ['net_cart' => 1], ['uid' => 1])
        ;

        $form = self::getContentOfForm(self::dispatchNewAction(), 'newRefund');

        self::assertMatchesRegularExpression('/name="refundForm\[lines\]\[0\]\[amount\]" value="20.00"/', $form);
        self::assertMatchesRegularExpression('/name="refundForm\[amountMode\]" value="net"/', $form);
    }

    #[Test]
    public function anUnchangedSuggestionIsCreatedWithTheSuggestedAmountsAndDerivesThePaymentStatus(): void
    {
        $response = self::submitForm(
            self::dispatchNewAction(),
            'newRefund',
            self::REFUND_CREATE_ROUTE,
            ['refundForm[lines][0][amount]' => '21.40', 'refundForm[status]' => RefundStatus::REFUNDED, 'refundForm[creditNoteNumber]' => 'CN-1']
        );

        self::assertSame(303, $response->getStatusCode(), 'The form must redirect to the order details.');
        self::assertEquals(
            [['reversal' => 7, 'status' => RefundStatus::REFUNDED, 'gross' => 21.4, 'credit_note_number' => 'CN-1']],
            self::castAmounts($this->fetchRows(self::REFUND_TABLE_NAME, ['reversal', 'status', 'gross', 'credit_note_number']))
        );
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $this->getStoredStatus(self::ORDER_PAYMENT_TABLE_NAME, 1));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The refund was successfully created.', $html);
        self::assertStringContainsString('The payment was successfully updated.', $html);
    }

    #[Test]
    public function aChangedGrossAmountGetsTheTaxOfItsTaxClassAndAFreeLineIsAdded(): void
    {
        self::submitForm(
            self::dispatchNewAction(),
            'newRefund',
            self::REFUND_CREATE_ROUTE,
            [
                'refundForm[lines][0][amount]' => '10,70',
                'refundForm[freeLine][title]' => 'Goodwill',
                'refundForm[freeLine][taxClassUid]' => '2',
                'refundForm[freeLine][amount]' => '5.95',
            ]
        );

        self::assertEquals(
            [
                ['type' => 'product', 'title' => 'Book', 'count' => 1, 'gross' => 10.7, 'net' => 10.0, 'tax' => 0.7, 'tax_class' => 1],
                ['type' => 'free', 'title' => 'Goodwill', 'count' => 0, 'gross' => 5.95, 'net' => 5.0, 'tax' => 0.95, 'tax_class' => 2],
            ],
            self::castAmounts($this->fetchRows(self::REFUND_LINE_TABLE_NAME, ['type', 'title', 'count', 'gross', 'net', 'tax', 'tax_class']))
        );
    }

    #[Test]
    public function aChangedNetAmountGetsTheTaxOfItsTaxClass(): void
    {
        self::submitForm(
            self::dispatchNewAction(['amountMode' => 'net']),
            'newRefund',
            self::REFUND_CREATE_ROUTE,
            ['refundForm[lines][0][amount]' => '15.00']
        );

        self::assertEquals(
            [['gross' => 16.05, 'net' => 15.0, 'tax' => 1.05]],
            self::castAmounts($this->fetchRows(self::REFUND_LINE_TABLE_NAME, ['gross', 'net', 'tax']))
        );
    }

    #[Test]
    public function aRemovedLineIsNotRefunded(): void
    {
        self::submitForm(
            self::dispatchNewAction(),
            'newRefund',
            self::REFUND_CREATE_ROUTE,
            ['refundForm[lines][0][amount]' => '21.40', 'refundForm[lines][0][remove]' => '1', 'refundForm[freeLine][amount]' => '1.00', 'refundForm[freeLine][taxClassUid]' => '2']
        );

        self::assertSame([['type' => 'free']], $this->fetchRows(self::REFUND_LINE_TABLE_NAME, ['type']));
    }

    #[Test]
    public function aRefusedRefundShowsTheFormAgainWithTheEnteredValues(): void
    {
        $response = self::submitForm(
            self::dispatchNewAction(['countsByOrderProductUid' => [12 => 1]]),
            'newRefund',
            self::REFUND_CREATE_ROUTE,
            ['refundForm[lines][0][amount]' => '20.00', 'refundForm[note]' => 'Mug broken']
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $this->fetchRows(self::REFUND_TABLE_NAME));
        $html = (string) $response->getBody();
        self::assertStringContainsString('More counts would be refunded than are canceled or returned, nothing was refunded: Mug.', $html);
        self::assertMatchesRegularExpression('/name="refundForm\[lines\]\[0\]\[amount\]" value="20.00"/', self::getContentOfForm($html, 'newRefund'));
        self::assertStringContainsString('Mug broken', $html);
    }

    #[Test]
    public function theOverrideReasonRefundsMoreCountsThanReturned(): void
    {
        self::submitForm(
            self::dispatchNewAction(['countsByOrderProductUid' => [12 => 1]]),
            'newRefund',
            self::REFUND_CREATE_ROUTE,
            ['refundForm[lines][0][amount]' => '23.80', 'refundForm[overrideReason]' => 'The customer keeps the broken mug']
        );

        self::assertSame([['override_reason' => 'The customer keeps the broken mug']], $this->fetchRows(self::REFUND_TABLE_NAME, ['override_reason']));
    }

    #[Test]
    public function theStatusFormOfARefundChangesItsStatusAndDerivesThePaymentStatus(): void
    {
        self::submitForm(self::dispatchNewAction(), 'newRefund', self::REFUND_CREATE_ROUTE, ['refundForm[lines][0][amount]' => '21.40']);
        $refundUid = $this->fetchRows(self::REFUND_TABLE_NAME, ['uid'])[0]['uid'] ?? 0;
        self::assertIsInt($refundUid);

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'refundStatus-' . $refundUid,
            self::REFUND_UPDATE_ROUTE,
            ['status' => RefundStatus::REFUNDED]
        );

        self::assertSame(RefundStatus::REFUNDED, $this->getStoredStatus(self::REFUND_TABLE_NAME, $refundUid));
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $this->getStoredStatus(self::ORDER_PAYMENT_TABLE_NAME, 1));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The status of the refund was successfully updated.', $html);
        self::assertStringNotContainsString('name="refundStatus-' . $refundUid . '"', $html, 'A refunded refund can not be changed anymore.');
    }

    #[Test]
    public function theStatusFormDoesNotChangeARefundOfAnotherOrder(): void
    {
        $this->createOrder(2, PaymentStatus::PAID, ShippingStatus::OPEN);
        (new PhpDataSet())->import([
            self::REFUND_TABLE_NAME => [
                ['uid' => 9, 'pid' => self::ORDER_STORAGE_PID, 'item' => 2, 'status' => RefundStatus::PENDING],
            ],
        ]);

        self::dispatchRequestWithQueryParameters(
            ['id' => self::ORDER_STORAGE_PID, 'orderItem' => 1, 'refund' => 9],
            self::REFUND_UPDATE_ROUTE,
            ['status' => RefundStatus::REFUNDED, 'fromStatus' => RefundStatus::PENDING]
        );

        self::assertSame(RefundStatus::PENDING, $this->getStoredStatus(self::REFUND_TABLE_NAME, 9));
        self::assertStringContainsString(
            'The refund does not belong to this order, nothing was changed.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    /**
     * Without counts the returned book of the return R-7 is suggested.
     *
     * @param array<string, mixed> $arguments
     */
    private static function dispatchNewAction(array $arguments = []): string
    {
        $queryParameters = ['id' => self::ORDER_STORAGE_PID, 'orderItem' => 1, ...$arguments];

        return (string) self::dispatchRequestWithQueryParameters($queryParameters, self::REFUND_NEW_ROUTE)->getBody();
    }

    /**
     * The database returns decimals as strings, e.g. "21.40000".
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function castAmounts(array $rows): array
    {
        return array_map(
            static function (array $row): array {
                foreach (['gross', 'net', 'tax'] as $field) {
                    if (array_key_exists($field, $row) && is_numeric($row[$field])) {
                        $row[$field] = (float) $row[$field];
                    }
                }

                return $row;
            },
            $rows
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
