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
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Tests\Fixtures\ShippingLabel\FakeCarrier;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Creates shipping and return labels with the forms of the order details in
 * the backend module, like a click of an editor does.
 */
final class ShippingLabelTest extends AbstractOrderStatusTestCase
{
    private const SHIPPING_LABEL_CREATE_ROUTE = 'cart_cart_orders.Backend\Order\ShippingLabel_create';

    private const SHIPPING_LABEL_CREATE_RETURN_ROUTE = 'cart_cart_orders.Backend\Order\ShippingLabel_createReturn';

    private const SHIPPING_LABEL_DOWNLOAD_ROUTE = 'cart_cart_orders.Backend\Order\ShippingLabel_download';

    private const ORDER_SHIPPING_LABEL_TABLE_NAME = 'tx_cart_domain_model_order_shippinglabel';

    protected array $orderStatusExtensionsToLoad = [
        'typo3conf/ext/cart/Tests/Fixtures/cart_fake_carrier',
    ];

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

        // the folder of the orders, the carrier gets the settings of the site of the order
        GeneralUtility::makeInstance(SiteWriter::class)->createNewBasicSite('main', 101, 'https://example.com/');

        $this->createOrder(1, PaymentStatus::PAID, ShippingStatus::OPEN);
        $this->getConnectionPool()->getConnectionForTable('tx_cart_domain_model_order_address')
            ->update('tx_cart_domain_model_order_address', ['street' => 'Main Street 1', 'zip' => '12345', 'city' => 'Berlin', 'country' => 'DE'], ['uid' => 1])
        ;
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_taxclass' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'title' => 'normal', 'value' => '19', 'calc' => '0.19'],
            ],
            'tx_cart_domain_model_order_product' => [
                ['uid' => 11, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'book', 'title' => 'Book', 'count' => 1, 'gross' => '20.00', 'shippable' => 1, 'tax_class' => 1],
            ],
            'tx_cart_domain_model_order_shipment' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => ShipmentStatus::OPEN, 'products' => 1],
            ],
            'tx_cart_domain_model_order_shipment_product' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'shipment' => 1, 'order_product' => 11, 'count' => 1],
            ],
            'tx_cart_domain_model_parceloption' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'title' => 'Parcel up to 5 kg', 'carrier' => 'fake', 'product' => 'NATIONAL', 'weight' => 5000, 'tracking' => 1, 'coverage' => 500, 'price' => '5.49'],
            ],
        ]);
    }

    #[Test]
    public function theShippingLabelFormCreatesAShippingLabelAndAReturnLabel(): void
    {
        $response = self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newShippingLabel-1',
            self::SHIPPING_LABEL_CREATE_ROUTE,
            ['shippingLabelForm[parcelOption]' => '1', 'shippingLabelForm[withReturnLabel]' => '1']
        );

        self::assertSame(303, $response->getStatusCode(), 'The form must redirect to the order details.');
        self::assertSame(
            [['shipment' => 1, 'type' => 'shipping'], ['shipment' => 1, 'type' => 'return']],
            $this->fetchRows(self::ORDER_SHIPPING_LABEL_TABLE_NAME, ['shipment', 'type'])
        );
    }

    #[Test]
    public function theReturnLabelFormCreatesAReturnLabelForTheOrder(): void
    {
        $response = self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newReturnLabel',
            self::SHIPPING_LABEL_CREATE_RETURN_ROUTE,
            ['returnLabelForm[carrier]' => 'fake', 'returnLabelForm[shippingLabel]' => '0']
        );

        self::assertSame(303, $response->getStatusCode(), 'The form must redirect to the order details.');
        self::assertSame([['shipment' => 0, 'type' => 'return']], $this->fetchRows(self::ORDER_SHIPPING_LABEL_TABLE_NAME, ['shipment', 'type']));
    }

    #[Test]
    public function theDocumentsOfTheReturnLabelAreDownloaded(): void
    {
        self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newReturnLabel',
            self::SHIPPING_LABEL_CREATE_RETURN_ROUTE,
            ['returnLabelForm[carrier]' => 'fake']
        );

        self::assertStringContainsString('QR code', (string) self::dispatchShowAction(1)->getBody());

        $label = self::dispatchDownloadAction(1);
        self::assertSame('application/pdf', $label->getHeaderLine('Content-Type'));
        self::assertSame('attachment; filename="fake-return-label-FAKE1.pdf"', $label->getHeaderLine('Content-Disposition'));
        self::assertSame('%PDF return label', (string) $label->getBody());

        $qrCode = self::dispatchDownloadAction(2);
        self::assertSame('image/png', $qrCode->getHeaderLine('Content-Type'));
        self::assertSame('attachment; filename="fake-return-qr-code-FAKE1.png"', $qrCode->getHeaderLine('Content-Disposition'));
        self::assertSame(FakeCarrier::QR_CODE_WITH_MULTIBYTE_SEQUENCES, (string) $qrCode->getBody());
        // counts bytes, mb_strlen() would count the multibyte sequences as one character each
        self::assertSame('17', $qrCode->getHeaderLine('Content-Length'));

        self::assertSame(303, self::dispatchDownloadAction(3)->getStatusCode(), 'A missing document must redirect to the order details.');
    }

    #[Test]
    public function theReturnLabelFormCreatesAReturnLabelForTheReturn(): void
    {
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_reversal' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'type' => 'return', 'status' => ReturnStatus::REQUESTED, 'return_number' => 'R-1', 'products' => 1],
            ],
            'tx_cart_domain_model_order_reversal_product' => [
                ['uid' => 1, 'pid' => self::ORDER_STORAGE_PID, 'reversal' => 1, 'order_product' => 11, 'count' => 1],
            ],
        ]);

        $response = self::submitForm(
            (string) self::dispatchShowAction(1)->getBody(),
            'newReturnLabel',
            self::SHIPPING_LABEL_CREATE_RETURN_ROUTE,
            ['returnLabelForm[carrier]' => 'fake', 'returnLabelForm[reversal]' => '1']
        );

        self::assertSame(303, $response->getStatusCode(), 'The form must redirect to the order details.');
        self::assertSame(
            [['reversal' => 1, 'type' => 'return']],
            $this->fetchRows(self::ORDER_SHIPPING_LABEL_TABLE_NAME, ['reversal', 'type'])
        );
        self::assertStringContainsString('data-return-label="1"', (string) self::dispatchShowAction(1)->getBody());
    }

    private static function dispatchDownloadAction(int $documentUid): ResponseInterface
    {
        return self::dispatchRequestWithQueryParameters(
            [
                'id' => self::ORDER_STORAGE_PID,
                'orderItem' => 1,
                'document' => $documentUid,
            ],
            self::SHIPPING_LABEL_DOWNLOAD_ROUTE
        );
    }

    /**
     * @param list<string> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function fetchRows(string $table, array $columns): array
    {
        return $this->getConnectionPool()->getConnectionForTable($table)
            ->select($columns, $table, [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative()
        ;
    }
}
