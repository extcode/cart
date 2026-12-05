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
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\ArrayUtility;

/**
 * Creates cancellations and returns and changes them with the forms of the
 * order details in the backend module, like a click of an editor does.
 */
final class OrderReturnTest extends AbstractOrderStatusTestCase
{
    private const ORDER_RETURN_CREATE_ROUTE = 'cart_cart_orders.Backend\Order\OrderReturn_create';

    private const ORDER_RETURN_UPDATE_ROUTE = 'cart_cart_orders.Backend\Order\OrderReturn_update';

    private const ORDER_RETURN_UPDATE_PRODUCTS_ROUTE = 'cart_cart_orders.Backend\Order\OrderReturn_updateProducts';

    private const ORDER_RETURN_TABLE_NAME = 'tx_cart_domain_model_order_return';

    private const ORDER_RETURN_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_return_product';

    private const ORDER_SHIPPING_TABLE_NAME = 'tx_cart_domain_model_order_shipping';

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

        $this->createOrder(1, PaymentStatus::PAID, ShippingStatus::OPEN);
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_taxclass' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'title' => 'normal', 'value' => '19', 'calc' => '0.19'],
            ],
            'tx_cart_domain_model_order_product' => [
                ['uid' => 11, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'book', 'title' => 'Book', 'count' => 3, 'shippable' => 1, 'tax_class' => 1],
                ['uid' => 12, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'mug', 'title' => 'Mug', 'count' => 1, 'shippable' => 1, 'cancelable' => 0, 'returnable' => 0, 'tax_class' => 1],
            ],
        ]);
    }

    #[Test]
    public function withoutTheFeatureToggleTheOrderDetailsShowNoCancellationsAndReturns(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'];
        assert(is_array($configuration));
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath($configuration, ['SYS', 'features', FulfillmentFeatureToggle::NAME], false);

        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringNotContainsString('Cancellations and returns', $html);
        self::assertStringNotContainsString('name="newCancellation"', $html);
    }

    #[Test]
    public function theCancelFormOffersTheCountsAvailableForCancellationWithThePresetRestockFlag(): void
    {
        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringContainsString('There are no cancellations or returns yet.', $html);
        $form = self::getContentOfForm($html, 'newCancellation');
        self::assertMatchesRegularExpression('/min="0" max="3" [^>]*name="countsByOrderProductUid\[11\]" value="0"/', $form);
        self::assertMatchesRegularExpression('/min="0" max="1" [^>]*name="countsByOrderProductUid\[12\]" value="0"/', $form);
        self::assertMatchesRegularExpression('/name="restockByOrderProductUid\[11\]" value="1" checked="checked"/', $form);
        self::assertStringContainsString('not cancelable', $form, 'A product which is not cancelable is offered with a hint.');
        self::assertStringNotContainsString('name="newReturn"', $html, 'Nothing is shipped, so nothing can be returned.');
    }

    #[Test]
    public function theCancelFormCreatesAnAcceptedCancellation(): void
    {
        $response = self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newCancellation',
            self::ORDER_RETURN_CREATE_ROUTE,
            [
                'countsByOrderProductUid[11]' => '1',
                'countsByOrderProductUid[12]' => '0',
                'reason' => 'Ordered twice',
                'note' => 'By phone',
            ]
        );

        self::assertSame(303, $response->getStatusCode(), 'The form must redirect to the order details.');
        self::assertSame(
            [['item' => 1, 'type' => 'cancellation', 'status' => CancellationStatus::ACCEPTED, 'reason' => 'Ordered twice', 'note' => 'By phone', 'override_reason' => '']],
            $this->fetchRows(self::ORDER_RETURN_TABLE_NAME, ['item', 'type', 'status', 'reason', 'note', 'override_reason'])
        );
        self::assertSame(
            [['order_product' => 11, 'count' => 1, 'restock' => 0, 'item_condition' => '']],
            $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['order_product', 'count', 'restock', 'item_condition']),
            'The restock flag is only stored if it is checked.'
        );
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The products were successfully canceled.', $html);
        self::assertStringContainsString('1 × Book (no restock)', self::normalizeWhitespace($html));
        self::assertStringNotContainsString('name="orderReturnStatus-', $html, 'An accepted cancellation can not be changed anymore.');
    }

    #[Test]
    public function theCancelFormCreatesNothingForAProductWhichIsNotCancelableWithoutOverrideReason(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newCancellation',
            self::ORDER_RETURN_CREATE_ROUTE,
            ['countsByOrderProductUid[12]' => '1']
        );

        self::assertSame([], $this->fetchRows(self::ORDER_RETURN_TABLE_NAME));
        self::assertStringContainsString(
            'Nothing was created: A product is not cancelable. Enter an override reason to create it anyway.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theCancelFormCancelsEverythingWithOverrideReasonAndDerivesTheShippingStatus(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newCancellation',
            self::ORDER_RETURN_CREATE_ROUTE,
            [
                'countsByOrderProductUid[11]' => '3',
                'countsByOrderProductUid[12]' => '1',
                'restockByOrderProductUid[11]' => '1',
                'restockByOrderProductUid[12]' => '1',
                'overrideReason' => 'Agreed by phone',
            ]
        );

        self::assertSame([['override_reason' => 'Agreed by phone']], $this->fetchRows(self::ORDER_RETURN_TABLE_NAME, ['override_reason']));
        self::assertSame(
            [['order_product' => 11, 'restock' => 1], ['order_product' => 12, 'restock' => 1]],
            $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['order_product', 'restock'])
        );
        self::assertSame(ShippingStatus::CANCELED, $this->getStoredStatus(self::ORDER_SHIPPING_TABLE_NAME, 1));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The products were successfully canceled.', $html);
        self::assertStringContainsString('The shipping was successfully updated.', $html);
        self::assertStringContainsString('Override reason: Agreed by phone', $html);
        self::assertStringNotContainsString('name="newCancellation"', $html, 'Nothing is available for a cancellation anymore.');
    }

    #[Test]
    public function theCancelFormStoresNothingWithoutCounts(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newCancellation',
            self::ORDER_RETURN_CREATE_ROUTE,
            ['countsByOrderProductUid[11]' => '0', 'countsByOrderProductUid[12]' => '']
        );

        self::assertSame([], $this->fetchRows(self::ORDER_RETURN_TABLE_NAME));
        self::assertStringContainsString(
            'Enter a count for at least one product, nothing was canceled or returned.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theReturnFormOffersTheShippedCountsWhichAreNotReturnedYet(): void
    {
        self::shipBooks(2);

        $html = (string) self::dispatchShowAction(1)->getBody();

        $form = self::getContentOfForm($html, 'newReturn');
        self::assertMatchesRegularExpression('/min="0" max="2" [^>]*name="countsByOrderProductUid\[11\]" value="0"/', $form);
        self::assertStringNotContainsString('countsByOrderProductUid[12]', $form, 'A product which is not shipped is not offered.');
        self::assertDoesNotMatchRegularExpression('/name="restockByOrderProductUid\[11\]" value="1" checked/', $form);
        self::assertSame(
            ['', ItemCondition::New->value, ItemCondition::Used->value, ItemCondition::Damaged->value],
            array_keys(self::getOptionsOfSelect($html, 'conditionsByOrderProductUid[11]', 'newReturn'))
        );
        self::assertArrayNotHasKey(ReturnStatus::REJECTED, self::getOptionsOfSelect($html, 'status', 'newReturn'));
    }

    #[Test]
    public function theReturnFormCreatesAReturn(): void
    {
        self::shipBooks(2);

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newReturn',
            self::ORDER_RETURN_CREATE_ROUTE,
            [
                'countsByOrderProductUid[11]' => '1',
                'conditionsByOrderProductUid[11]' => ItemCondition::Used->value,
                'restockByOrderProductUid[11]' => '1',
                'status' => ReturnStatus::RECEIVED,
                'returnNumber' => 'R-1',
                'reason' => 'Too small',
            ]
        );

        self::assertSame(
            [['type' => 'return', 'status' => ReturnStatus::RECEIVED, 'return_number' => 'R-1', 'reason' => 'Too small']],
            $this->fetchRows(self::ORDER_RETURN_TABLE_NAME, ['type', 'status', 'return_number', 'reason'])
        );
        self::assertSame(
            [['order_product' => 11, 'count' => 1, 'restock' => 1, 'item_condition' => ItemCondition::Used->value]],
            $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['order_product', 'count', 'restock', 'item_condition'])
        );
        self::assertSame(ShippingStatus::OPEN, $this->getStoredStatus(self::ORDER_SHIPPING_TABLE_NAME, 1), 'A return does not change the shipping status.');
        self::assertStringContainsString('The return was successfully created.', (string) self::dispatchShowAction(1)->getBody());
    }

    #[Test]
    public function theReturnFormStoresNothingIfACountExceedsTheCountAvailableForReturn(): void
    {
        self::shipBooks(2);

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newReturn',
            self::ORDER_RETURN_CREATE_ROUTE,
            ['countsByOrderProductUid[11]' => '3', 'status' => ReturnStatus::REQUESTED]
        );

        self::assertSame([], $this->fetchRows(self::ORDER_RETURN_TABLE_NAME));
        self::assertStringContainsString(
            'The counts must not exceed the counts available for a cancellation or return, nothing was created: Book',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theStatusFormOfAReturnChangesItsStatus(): void
    {
        $orderReturnUid = $this->createReturn(ReturnStatus::REQUESTED);

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'orderReturnStatus-' . $orderReturnUid,
            self::ORDER_RETURN_UPDATE_ROUTE,
            ['status' => ReturnStatus::ACCEPTED]
        );

        self::assertSame(ReturnStatus::ACCEPTED, $this->getStoredStatus(self::ORDER_RETURN_TABLE_NAME, $orderReturnUid));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The status of the cancellation or return was successfully updated.', $html);
        self::assertStringNotContainsString('name="orderReturnStatus-' . $orderReturnUid . '"', $html);
        self::assertStringNotContainsString('name="orderReturnProducts-' . $orderReturnUid . '"', $html);
    }

    #[Test]
    public function theProductsFormOfAReturnChangesTheConditionAndTheRestockFlag(): void
    {
        $orderReturnUid = $this->createReturn(ReturnStatus::REQUESTED);
        $orderReturnProductUid = $this->fetchOrderReturnProductUid();
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertSame('', self::getSelectedOptionOfSelect($html, 'conditionsByOrderReturnProductUid[' . $orderReturnProductUid . ']', 'orderReturnProducts-' . $orderReturnUid) ?? '');

        self::submitForm(
            $html,
            'orderReturnProducts-' . $orderReturnUid,
            self::ORDER_RETURN_UPDATE_PRODUCTS_ROUTE,
            [
                'conditionsByOrderReturnProductUid[' . $orderReturnProductUid . ']' => ItemCondition::Damaged->value,
                'restockByOrderReturnProductUid[' . $orderReturnProductUid . ']' => '1',
            ]
        );

        self::assertSame(
            [['restock' => 1, 'item_condition' => ItemCondition::Damaged->value]],
            $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['restock', 'item_condition'])
        );
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The products were successfully updated.', $html);
        self::assertSame(
            ItemCondition::Damaged->value,
            self::getSelectedOptionOfSelect($html, 'conditionsByOrderReturnProductUid[' . $orderReturnProductUid . ']', 'orderReturnProducts-' . $orderReturnUid)
        );
    }

    #[Test]
    public function theProductsFormChangesNothingIfTheStatusWasChangedInTheMeantime(): void
    {
        $orderReturnUid = $this->createReturn(ReturnStatus::REQUESTED);
        $orderReturnProductUid = $this->fetchOrderReturnProductUid();
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::submitForm($html, 'orderReturnStatus-' . $orderReturnUid, self::ORDER_RETURN_UPDATE_ROUTE, ['status' => ReturnStatus::ACCEPTED]);

        self::submitForm(
            $html,
            'orderReturnProducts-' . $orderReturnUid,
            self::ORDER_RETURN_UPDATE_PRODUCTS_ROUTE,
            ['restockByOrderReturnProductUid[' . $orderReturnProductUid . ']' => '1']
        );

        self::assertSame([['restock' => 0]], $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['restock']));
        self::assertStringContainsString(
            'The status of the cancellation or return was changed in the meantime, e.g. in another tab. Nothing was changed, please check the current products.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theFormsDoNotChangeAReturnOfAnotherOrder(): void
    {
        $this->createOrder(2, PaymentStatus::PAID, ShippingStatus::OPEN);
        (new PhpDataSet())->import([
            self::ORDER_RETURN_TABLE_NAME => [
                ['uid' => 7, 'pid' => self::ORDER_STORAGE_PID, 'item' => 2, 'type' => 'return', 'status' => ReturnStatus::REQUESTED],
            ],
        ]);

        self::dispatchRequestWithQueryParameters(
            ['id' => self::ORDER_STORAGE_PID, 'orderItem' => 1, 'orderReturn' => 7],
            self::ORDER_RETURN_UPDATE_ROUTE,
            ['status' => ReturnStatus::RECEIVED, 'fromStatus' => ReturnStatus::REQUESTED]
        );

        self::assertSame(ReturnStatus::REQUESTED, $this->getStoredStatus(self::ORDER_RETURN_TABLE_NAME, 7));
        self::assertStringContainsString(
            'The cancellation or return does not belong to this order, nothing was changed.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    private static function shipBooks(int $count): void
    {
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_shipment' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => ShipmentStatus::SHIPPED, 'products' => 1],
            ],
            'tx_cart_domain_model_order_shipment_product' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'shipment' => 1, 'order_product' => 11, 'count' => $count],
            ],
        ]);
    }

    private function createReturn(string $status): int
    {
        self::shipBooks(2);
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newReturn',
            self::ORDER_RETURN_CREATE_ROUTE,
            ['countsByOrderProductUid[11]' => '1', 'status' => $status]
        );

        $orderReturnUid = $this->fetchRows(self::ORDER_RETURN_TABLE_NAME, ['uid'])[0]['uid'] ?? 0;
        self::assertIsInt($orderReturnUid);

        return $orderReturnUid;
    }

    private function fetchOrderReturnProductUid(): int
    {
        $orderReturnProductUid = $this->fetchRows(self::ORDER_RETURN_PRODUCT_TABLE_NAME, ['uid'])[0]['uid'] ?? 0;
        self::assertIsInt($orderReturnProductUid);

        return $orderReturnProductUid;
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
