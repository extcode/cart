<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Shipment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\RemainingShipmentFactory;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(RemainingShipmentFactory::class)]
final class RemainingShipmentFactoryTest extends FunctionalTestCase
{
    use TestingFramework;

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private RemainingShipmentFactory $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderWithProducts.php');

        $subject = $this->get(RemainingShipmentFactory::class);
        self::assertInstanceOf(RemainingShipmentFactory::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function theShipmentContainsTheCountsOfShippableProductsWhichAreNotInShipments(): void
    {
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_shipment' => [
                ['uid' => 1, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::OPEN, 'products' => 1],
                ['uid' => 2, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::CANCELED, 'products' => 1],
            ],
            'tx_cart_domain_model_order_shipment_product' => [
                ['uid' => 1, 'pid' => 105, 'shipment' => 1, 'order_product' => 11, 'count' => 1],
                ['uid' => 2, 'pid' => 105, 'shipment' => 2, 'order_product' => 12, 'count' => 1],
            ],
        ]);

        $shipment = $this->subject->createWithAllCountsAvailableForShipment(1, ShipmentStatus::SHIPPED);

        self::assertNotNull($shipment);
        self::assertSame(1, $shipment->orderItemUid);
        self::assertSame(ShipmentStatus::SHIPPED, $shipment->status);
        self::assertSame(0, $shipment->uid);
        self::assertSame(
            [[11, 2], [12, 1]],
            array_map(
                static fn (ShipmentProduct $shipmentProduct): array => [$shipmentProduct->orderProductUid, $shipmentProduct->count],
                $shipment->products
            )
        );
    }

    #[Test]
    public function thereIsNoShipmentIfAllShippableProductsAreInShipments(): void
    {
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_shipment' => [
                ['uid' => 1, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::IN_PROCESS, 'products' => 2],
            ],
            'tx_cart_domain_model_order_shipment_product' => [
                ['uid' => 1, 'pid' => 105, 'shipment' => 1, 'order_product' => 11, 'count' => 3],
                ['uid' => 2, 'pid' => 105, 'shipment' => 1, 'order_product' => 12, 'count' => 1],
            ],
        ]);

        self::assertNull($this->subject->createWithAllCountsAvailableForShipment(1, ShipmentStatus::SHIPPED));
    }
}
