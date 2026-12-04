<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Updates;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle;
use Extcode\Cart\Updates\OrderShipmentsUpdate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardRegistry;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(OrderShipmentsUpdate::class)]
final class OrderShipmentsUpdateTest extends FunctionalTestCase
{
    use TestingFramework;

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'features' => [
                FeatureToggle::NAME => true,
            ],
        ],
    ];

    private OrderShipmentsUpdate $subject;

    private BufferedOutput $output;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/Fixtures/OrderShipments.php');

        $registry = $this->get(UpgradeWizardRegistry::class);
        self::assertInstanceOf(UpgradeWizardRegistry::class, $registry);
        $subject = $registry->getUpgradeWizard(OrderShipmentsUpdate::IDENTIFIER);
        self::assertInstanceOf(OrderShipmentsUpdate::class, $subject);
        $this->subject = $subject;
        $this->output = new BufferedOutput();
        $this->subject->setOutput($this->output);
    }

    #[Test]
    public function updateIsNecessaryForShippedOrdersWithoutShipments(): void
    {
        self::assertTrue($this->subject->updateNecessary());
    }

    #[Test]
    public function updateIsNotNecessaryWithoutTheFeatureToggle(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'];
        assert(is_array($configuration));
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath($configuration, ['SYS', 'features', FeatureToggle::NAME], false);

        self::assertFalse($this->subject->updateNecessary());
    }

    #[Test]
    public function updateIsNotNecessaryAfterTheUpdate(): void
    {
        self::assertTrue($this->subject->executeUpdate());

        self::assertFalse($this->subject->updateNecessary());
    }

    #[Test]
    public function createsOneShippedShipmentWithAllShippableProductsOfAShippedOrder(): void
    {
        self::assertTrue($this->subject->executeUpdate());

        $shipments = self::getShipmentsOfOrderItem(1);
        self::assertCount(1, $shipments);
        self::assertSame('shipped', $shipments[0]['status']);
        self::assertSame(2, $shipments[0]['products']);
        self::assertSame(105, $shipments[0]['pid']);
        self::assertSame(
            [['order_product' => 11, 'count' => 3], ['order_product' => 12, 'count' => 1]],
            self::getShipmentProducts($shipments[0]['uid'])
        );
        self::assertSame(1, self::getOrderItem(1)['shipments']);
    }

    #[Test]
    public function takesTheShippedDateFromTheLatestChangeOfTheShippingStatusToShipped(): void
    {
        $this->subject->executeUpdate();

        self::assertSame(1767200000, self::getShipmentsOfOrderItem(1)[0]['shipped_date']);
    }

    #[Test]
    public function leavesTheShippedDateEmptyIfTheOrderHistoryDoesNotKnowIt(): void
    {
        $this->subject->executeUpdate();

        $shipments = self::getShipmentsOfOrderItem(6);
        self::assertCount(1, $shipments);
        self::assertSame(0, $shipments[0]['shipped_date']);
        self::assertSame(
            [['order_product' => 61, 'count' => 2]],
            self::getShipmentProducts($shipments[0]['uid'])
        );
    }

    #[Test]
    public function addsTheShipmentToTheOrderHistory(): void
    {
        $this->subject->executeUpdate();

        $shipmentUid = self::getShipmentsOfOrderItem(1)[0]['uid'];
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_cart_domain_model_order_change');
        $orderChange = $queryBuilder
            ->select('type', 'subject', 'old_value', 'new_value', 'source', 'initiator', 'data')
            ->from('tx_cart_domain_model_order_change')
            ->where(
                $queryBuilder->expr()->eq('item', 1),
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter('shipment_status'))
            )
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        self::assertSame(
            [[
                'type' => 'shipment_status',
                'subject' => 'shipment:' . $shipmentUid,
                'old_value' => '',
                'new_value' => 'shipped',
                'source' => 'cli',
                'initiator' => OrderShipmentsUpdate::IDENTIFIER,
                'data' => '{"products":[{"orderProduct":11,"count":3},{"orderProduct":12,"count":1}]}',
            ]],
            $orderChange
        );
    }

    #[Test]
    public function keepsTheShippingStatusOfTheOrder(): void
    {
        $this->subject->executeUpdate();

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_cart_domain_model_order_shipping');
        $status = $queryBuilder
            ->select('status')
            ->from('tx_cart_domain_model_order_shipping')
            ->where($queryBuilder->expr()->eq('item', 1))
            ->executeQuery()
            ->fetchOne()
        ;

        self::assertSame('shipped', $status);
    }

    #[Test]
    public function skipsOrdersWhichAreNotShippedHaveShipmentsAreDeletedOrHaveNoShippableProducts(): void
    {
        $this->subject->executeUpdate();

        self::assertSame([], self::getShipmentsOfOrderItem(2));
        self::assertSame([], self::getShipmentsOfOrderItem(3));
        self::assertCount(1, self::getShipmentsOfOrderItem(4));
        self::assertSame([], self::getShipmentsOfOrderItem(5));
        self::assertStringContainsString('Created 2 shipment(s).', $this->output->fetch());
    }

    /**
     * @return list<array{uid: int, pid: int, status: string, products: int, shipped_date: int}>
     */
    private static function getShipmentsOfOrderItem(int $orderItemUid): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_cart_domain_model_order_shipment');
        $rows = $queryBuilder
            ->select('uid', 'pid', 'status', 'products', 'shipped_date')
            ->from('tx_cart_domain_model_order_shipment')
            ->where($queryBuilder->expr()->eq('item', $orderItemUid))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        return array_map(
            static fn (array $row): array => [
                'uid' => self::toInt($row['uid']),
                'pid' => self::toInt($row['pid']),
                'status' => is_string($row['status']) ? $row['status'] : '',
                'products' => self::toInt($row['products']),
                'shipped_date' => self::toInt($row['shipped_date']),
            ],
            $rows
        );
    }

    /**
     * @return list<array{order_product: int, count: int}>
     */
    private static function getShipmentProducts(int $shipmentUid): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_cart_domain_model_order_shipment_product');
        $rows = $queryBuilder
            ->select('order_product', 'count')
            ->from('tx_cart_domain_model_order_shipment_product')
            ->where($queryBuilder->expr()->eq('shipment', $shipmentUid))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        return array_map(
            static fn (array $row): array => [
                'order_product' => self::toInt($row['order_product']),
                'count' => self::toInt($row['count']),
            ],
            $rows
        );
    }

    /**
     * @return array{shipments: int}
     */
    private static function getOrderItem(int $orderItemUid): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_cart_domain_model_order_item');
        $shipments = $queryBuilder
            ->select('shipments')
            ->from('tx_cart_domain_model_order_item')
            ->where($queryBuilder->expr()->eq('uid', $orderItemUid))
            ->executeQuery()
            ->fetchOne()
        ;

        return ['shipments' => self::toInt($shipments)];
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
