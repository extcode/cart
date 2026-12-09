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
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\ArrayUtility;

/**
 * Creates shipments and changes their status with the forms of the order
 * details in the backend module, like a click of an editor does.
 */
final class ShipmentTest extends AbstractOrderStatusTestCase
{
    private const SHIPMENT_CREATE_ROUTE = 'cart_cart_orders.Backend\Order\Shipment_create';

    private const SHIPMENT_UPDATE_ROUTE = 'cart_cart_orders.Backend\Order\Shipment_update';

    private const SHIPPING_UPDATE_ROUTE = 'cart_cart_orders.Backend\Order\Shipping_update';

    private const ORDER_SHIPMENT_TABLE_NAME = 'tx_cart_domain_model_order_shipment';

    private const ORDER_SHIPMENT_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_shipment_product';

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
                ['uid' => 12, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'mug', 'title' => 'Mug', 'count' => 1, 'shippable' => 1, 'tax_class' => 1],
                ['uid' => 13, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'download', 'title' => 'Download', 'count' => 1, 'shippable' => 0, 'tax_class' => 1],
            ],
        ]);
    }

    #[Test]
    public function withoutTheFeatureToggleTheOrderDetailsShowNoShipments(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'];
        assert(is_array($configuration));
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath($configuration, ['SYS', 'features', FulfillmentFeatureToggle::NAME], false);

        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringNotContainsString('Shipments', $html);
        self::assertStringNotContainsString('name="newShipment"', $html);
        self::assertArrayHasKey(ShippingStatus::PARTIALLY_SHIPPED, self::getOptionsOfSelect($html, 'status', 'shippingStatus'));
    }

    #[Test]
    public function theCreateFormOffersTheCountsAvailableForShipmentOfShippableProducts(): void
    {
        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringContainsString('There are no shipments yet.', $html);
        $form = self::getContentOfForm($html, 'newShipment');
        self::assertMatchesRegularExpression('/name="shipmentForm\[countsByOrderProductUid\]\[11\]" value="3"/', $form);
        self::assertMatchesRegularExpression('/name="shipmentForm\[countsByOrderProductUid\]\[12\]" value="1"/', $form);
        self::assertStringNotContainsString('shipmentForm[countsByOrderProductUid][13]', $form, 'A product which is not shippable is not offered.');
        self::assertArrayNotHasKey(ShipmentStatus::CANCELED, self::getOptionsOfSelect($html, 'shipmentForm[status]', 'newShipment'));
    }

    #[Test]
    public function theCreateFormCreatesAShipmentAndDerivesTheShippingStatus(): void
    {
        $response = self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShipment',
            self::SHIPMENT_CREATE_ROUTE,
            [
                'shipmentForm[countsByOrderProductUid][11]' => '1',
                'shipmentForm[countsByOrderProductUid][12]' => '0',
                'shipmentForm[status]' => ShipmentStatus::SHIPPED,
                'shipmentForm[carrier]' => 'DHL',
                'shipmentForm[trackingNumber]' => '0034 0434',
                'shipmentForm[trackingUrl]' => 'https://tracking.example.com/0034',
                'shipmentForm[note]' => 'First parcel',
            ]
        );

        self::assertSame(303, $response->getStatusCode(), 'The form must redirect to the order details.');
        $shipmentRows = $this->fetchRows(self::ORDER_SHIPMENT_TABLE_NAME, ['item', 'status', 'carrier', 'tracking_number', 'tracking_url', 'note']);
        self::assertSame(
            [['item' => 1, 'status' => ShipmentStatus::SHIPPED, 'carrier' => 'DHL', 'tracking_number' => '0034 0434', 'tracking_url' => 'https://tracking.example.com/0034', 'note' => 'First parcel']],
            $shipmentRows
        );
        self::assertSame([['order_product' => 11, 'count' => 1]], $this->fetchRows(self::ORDER_SHIPMENT_PRODUCT_TABLE_NAME, ['order_product', 'count']));
        self::assertSame(ShippingStatus::PARTIALLY_SHIPPED, $this->getStoredStatus(self::ORDER_SHIPPING_TABLE_NAME, 1));

        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The shipment was successfully created.', $html);
        self::assertStringContainsString('The shipping was successfully updated.', $html);
        self::assertStringContainsString('1 × Book', $html);
        self::assertStringContainsString('<a href="https://tracking.example.com/0034" target="_blank" rel="noopener noreferrer">0034 0434</a>', $html);
        self::assertSame(ShippingStatus::PARTIALLY_SHIPPED, self::getSelectedOptionOfSelect($html, 'status', 'shippingStatus'));
    }

    #[Test]
    public function theCreateFormStoresNothingIfACountExceedsTheCountAvailableForShipment(): void
    {
        $html = (string) self::dispatchShowAction(1)->getBody();

        self::submitForm($html, 'newShipment', self::SHIPMENT_CREATE_ROUTE, ['shipmentForm[countsByOrderProductUid][11]' => '2', 'shipmentForm[countsByOrderProductUid][12]' => '0']);
        self::submitForm($html, 'newShipment', self::SHIPMENT_CREATE_ROUTE, ['shipmentForm[countsByOrderProductUid][11]' => '2', 'shipmentForm[countsByOrderProductUid][12]' => '1']);

        self::assertCount(1, $this->fetchRows(self::ORDER_SHIPMENT_TABLE_NAME));
        self::assertStringContainsString(
            'The counts of the shipments must not exceed the ordered counts, no shipment was created: Book',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theCreateFormStoresNothingWithoutCounts(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShipment',
            self::SHIPMENT_CREATE_ROUTE,
            ['shipmentForm[countsByOrderProductUid][11]' => '0', 'shipmentForm[countsByOrderProductUid][12]' => '']
        );

        self::assertSame([], $this->fetchRows(self::ORDER_SHIPMENT_TABLE_NAME));
        self::assertStringContainsString(
            'Enter a count for at least one product, no shipment was created.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theCreateFormStoresNothingWithATrackingUrlWhichIsNoHttpUrl(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShipment',
            self::SHIPMENT_CREATE_ROUTE,
            ['shipmentForm[countsByOrderProductUid][11]' => '1', 'shipmentForm[trackingUrl]' => 'javascript:alert(1)']
        );

        self::assertSame([], $this->fetchRows(self::ORDER_SHIPMENT_TABLE_NAME));
        self::assertStringContainsString(
            'The tracking URL "javascript:alert(1)" must start with http:// or https://, no shipment was created.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theStatusFormOfAShipmentChangesItsStatus(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShipment',
            self::SHIPMENT_CREATE_ROUTE,
            ['shipmentForm[countsByOrderProductUid][11]' => '3', 'shipmentForm[countsByOrderProductUid][12]' => '1', 'shipmentForm[status]' => ShipmentStatus::IN_PROCESS]
        );
        $shipmentUid = $this->fetchShipmentUids()[0];

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shipmentStatus-' . $shipmentUid,
            self::SHIPMENT_UPDATE_ROUTE,
            ['shipmentStatusForm[status]' => ShipmentStatus::SHIPPED]
        );

        self::assertSame(ShipmentStatus::SHIPPED, $this->getStoredStatus(self::ORDER_SHIPMENT_TABLE_NAME, $shipmentUid));
        self::assertSame(ShippingStatus::SHIPPED, $this->getStoredStatus(self::ORDER_SHIPPING_TABLE_NAME, 1));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The shipment was successfully updated.', $html);
        self::assertStringContainsString('The shipping was successfully updated.', $html);
        self::assertSame(ShipmentStatus::SHIPPED, self::getSelectedOptionOfSelect($html, 'shipmentStatusForm[status]', 'shipmentStatus-' . $shipmentUid));
        self::assertStringNotContainsString('name="newShipment"', $html, 'Nothing is available for a shipment anymore.');
    }

    #[Test]
    public function aShippedShipmentCanNotBeCanceled(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShipment',
            self::SHIPMENT_CREATE_ROUTE,
            ['shipmentForm[countsByOrderProductUid][11]' => '3', 'shipmentForm[status]' => ShipmentStatus::SHIPPED]
        );
        $shipmentUid = $this->fetchShipmentUids()[0];

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shipmentStatus-' . $shipmentUid,
            self::SHIPMENT_UPDATE_ROUTE,
            ['shipmentStatusForm[status]' => ShipmentStatus::CANCELED]
        );

        self::assertSame(ShipmentStatus::SHIPPED, $this->getStoredStatus(self::ORDER_SHIPMENT_TABLE_NAME, $shipmentUid));
        self::assertStringContainsString(
            'The shipment status can not be changed to "canceled"',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theOrderDetailsProvideTheOrderNumberToConfirmACorrection(): void
    {
        $this->createShippedShipment();

        self::assertStringContainsString(
            'data-correction-confirmation="O-001"',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function aShippedShipmentIsNotChangedBackWithoutTheOrderNumber(): void
    {
        $shipmentUid = $this->createShippedShipment();

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shipmentStatus-' . $shipmentUid,
            self::SHIPMENT_UPDATE_ROUTE,
            ['shipmentStatusForm[status]' => ShipmentStatus::OPEN, 'shipmentStatusForm[correctionConfirmation]' => 'O-002']
        );

        self::assertSame(ShipmentStatus::SHIPPED, $this->getStoredStatus(self::ORDER_SHIPMENT_TABLE_NAME, $shipmentUid));
        self::assertStringContainsString(
            'Changing a shipped shipment back to "open" corrects a mistake and has to be confirmed with the order number, nothing was changed.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function aShippedShipmentIsChangedBackWithTheOrderNumber(): void
    {
        $shipmentUid = $this->createShippedShipment();

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shipmentStatus-' . $shipmentUid,
            self::SHIPMENT_UPDATE_ROUTE,
            ['shipmentStatusForm[status]' => ShipmentStatus::OPEN, 'shipmentStatusForm[correctionConfirmation]' => ' O-001 ']
        );

        self::assertSame(ShipmentStatus::OPEN, $this->getStoredStatus(self::ORDER_SHIPMENT_TABLE_NAME, $shipmentUid));
        self::assertSame(ShippingStatus::IN_PROCESS, $this->getStoredStatus(self::ORDER_SHIPPING_TABLE_NAME, 1));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The shipment was successfully updated.', $html);
        self::assertStringContainsString('<li>Correction of a shipped shipment</li>', $html);
    }

    #[Test]
    public function aShippedShipmentIsNotChangedBackIfItsProductsAreReturned(): void
    {
        $shipmentUid = $this->createShippedShipment();
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_reversal' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'type' => 'return', 'status' => 'received', 'products' => 1],
            ],
            'tx_cart_domain_model_order_reversal_product' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'reversal' => 1, 'order_product' => 11, 'count' => 1],
            ],
        ]);

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shipmentStatus-' . $shipmentUid,
            self::SHIPMENT_UPDATE_ROUTE,
            ['shipmentStatusForm[status]' => ShipmentStatus::OPEN, 'shipmentStatusForm[correctionConfirmation]' => 'O-001']
        );

        self::assertSame(ShipmentStatus::SHIPPED, $this->getStoredStatus(self::ORDER_SHIPMENT_TABLE_NAME, $shipmentUid));
        self::assertStringContainsString(
            'The shipment can not be changed back, products of it are in returns which are not rejected, nothing was changed. Reject these returns first: Book',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theStatusFormDoesNotChangeAShipmentOfAnotherOrder(): void
    {
        $this->createOrder(2, PaymentStatus::PAID, ShippingStatus::OPEN);
        (new PhpDataSet())->import([
            self::ORDER_SHIPMENT_TABLE_NAME => [
                ['uid' => 6, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => ShipmentStatus::OPEN],
                ['uid' => 7, 'pid' => self::ORDER_STORAGE_PID, 'item' => 2, 'status' => ShipmentStatus::OPEN],
            ],
        ]);

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shipmentStatus-6',
            self::SHIPMENT_UPDATE_ROUTE,
            ['shipmentStatusForm[shipment]' => '7', 'shipmentStatusForm[status]' => ShipmentStatus::IN_PROCESS]
        );

        self::assertSame(ShipmentStatus::OPEN, $this->getStoredStatus(self::ORDER_SHIPMENT_TABLE_NAME, 7));
        self::assertStringContainsString(
            'The shipment does not belong to this order, nothing was changed.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function partiallyShippedIsNotOfferedInTheShippingSelect(): void
    {
        self::assertArrayNotHasKey(
            ShippingStatus::PARTIALLY_SHIPPED,
            self::getOptionsOfSelect((string) self::dispatchShowAction(1)->getBody(), 'status', 'shippingStatus')
        );
    }

    #[Test]
    public function choosingShippedForTheOrderShipsAllCountsAvailableForShipment(): void
    {
        (new PhpDataSet())->import([
            self::ORDER_SHIPMENT_TABLE_NAME => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => ShipmentStatus::SHIPPED, 'products' => 1],
            ],
            self::ORDER_SHIPMENT_PRODUCT_TABLE_NAME => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'shipment' => 1, 'order_product' => 11, 'count' => 1],
            ],
        ]);

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shippingStatus',
            self::SHIPPING_UPDATE_ROUTE,
            ['status' => ShippingStatus::SHIPPED]
        );

        self::assertSame(
            [['shipment' => 2, 'order_product' => 11, 'count' => 2], ['shipment' => 2, 'order_product' => 12, 'count' => 1]],
            array_slice($this->fetchRows(self::ORDER_SHIPMENT_PRODUCT_TABLE_NAME, ['shipment', 'order_product', 'count']), 1)
        );
        self::assertSame(ShipmentStatus::SHIPPED, $this->getStoredStatus(self::ORDER_SHIPMENT_TABLE_NAME, 2));
        self::assertSame(ShippingStatus::SHIPPED, $this->getStoredStatus(self::ORDER_SHIPPING_TABLE_NAME, 1));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The shipment was successfully created.', $html);
        self::assertStringContainsString('The shipping was successfully updated.', $html);
    }

    #[Test]
    public function choosingShippedForTheOrderChangesNothingIfAllCountsAreInShipmentsWhichAreNotShipped(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShipment',
            self::SHIPMENT_CREATE_ROUTE,
            ['shipmentForm[countsByOrderProductUid][11]' => '3', 'shipmentForm[countsByOrderProductUid][12]' => '1', 'shipmentForm[status]' => ShipmentStatus::IN_PROCESS]
        );

        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'shippingStatus',
            self::SHIPPING_UPDATE_ROUTE,
            ['status' => ShippingStatus::SHIPPED]
        );

        self::assertCount(1, $this->fetchShipmentUids());
        self::assertSame(ShippingStatus::OPEN, $this->getStoredStatus(self::ORDER_SHIPPING_TABLE_NAME, 1));
        self::assertStringContainsString(
            'All shippable products are in shipments already. Change the status of these shipments to shipped, nothing was changed.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    private function createShippedShipment(): int
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShipment',
            self::SHIPMENT_CREATE_ROUTE,
            ['shipmentForm[countsByOrderProductUid][11]' => '3', 'shipmentForm[countsByOrderProductUid][12]' => '1', 'shipmentForm[status]' => ShipmentStatus::SHIPPED]
        );

        return $this->fetchShipmentUids()[0];
    }

    /**
     * @return list<int>
     */
    private function fetchShipmentUids(): array
    {
        return array_map(
            static fn (array $row): int => is_numeric($row['uid']) ? (int) $row['uid'] : 0,
            $this->fetchRows(self::ORDER_SHIPMENT_TABLE_NAME, ['uid'])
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
