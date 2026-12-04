<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantities;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantity;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Fulfillment\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(OrderProductQuantityCalculator::class)]
#[CoversClass(OrderProductQuantity::class)]
#[CoversClass(OrderProductQuantities::class)]
final class OrderProductQuantityCalculatorTest extends FunctionalTestCase
{
    use TestingFramework;

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private OrderProductQuantityCalculator $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/Fixtures/OrderWithProducts.php');

        $subject = $this->get(OrderProductQuantityCalculator::class);
        self::assertInstanceOf(OrderProductQuantityCalculator::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function calculateForOrderItemReturnsTheQuantitiesOfTheOrderedProductsFromTheShipments(): void
    {
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_shipment' => [
                ['uid' => 1, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::SHIPPED],
                ['uid' => 2, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::DELIVERED],
                ['uid' => 3, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::IN_PROCESS],
                ['uid' => 4, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::CANCELED],
                ['uid' => 5, 'pid' => 105, 'item' => 1, 'status' => ShipmentStatus::SHIPPED, 'deleted' => 1],
                ['uid' => 6, 'pid' => 105, 'item' => 2, 'status' => ShipmentStatus::SHIPPED],
            ],
            'tx_cart_domain_model_order_shipment_product' => [
                ['uid' => 1, 'pid' => 105, 'shipment' => 1, 'order_product' => 11, 'count' => 1],
                ['uid' => 2, 'pid' => 105, 'shipment' => 2, 'order_product' => 11, 'count' => 1],
                ['uid' => 3, 'pid' => 105, 'shipment' => 3, 'order_product' => 12, 'count' => 1],
                ['uid' => 4, 'pid' => 105, 'shipment' => 4, 'order_product' => 11, 'count' => 1],
                ['uid' => 5, 'pid' => 105, 'shipment' => 5, 'order_product' => 11, 'count' => 1],
                ['uid' => 6, 'pid' => 105, 'shipment' => 6, 'order_product' => 21, 'count' => 1],
            ],
        ]);

        $orderProductQuantities = iterator_to_array($this->subject->calculateForOrderItem(1));

        self::assertSame([11, 12, 13], array_keys($orderProductQuantities));
        self::assertSame(
            [
                11 => [true, 3, 2, 2, 1],
                12 => [true, 1, 1, 0, 0],
                13 => [false, 1, 0, 0, 0],
            ],
            array_map(
                static fn (OrderProductQuantity $orderProductQuantity): array => [
                    $orderProductQuantity->isShippable,
                    $orderProductQuantity->orderedCount,
                    $orderProductQuantity->countInUncanceledShipments,
                    $orderProductQuantity->shippedCount,
                    $orderProductQuantity->getCountAvailableForShipment(),
                ],
                $orderProductQuantities
            )
        );
    }

    #[Test]
    public function calculateForOrderItemReturnsTheQuantitiesOfTheOrderedProductsFromTheCancellationsAndReturns(): void
    {
        $cancellation = OrderReturnType::Cancellation->value;
        $return = OrderReturnType::Return->value;
        (new PhpDataSet())->import([
            'tx_cart_domain_model_order_return' => [
                ['uid' => 1, 'pid' => 105, 'item' => 1, 'type' => $cancellation, 'status' => CancellationStatus::ACCEPTED],
                ['uid' => 2, 'pid' => 105, 'item' => 1, 'type' => $cancellation, 'status' => CancellationStatus::REQUESTED],
                ['uid' => 3, 'pid' => 105, 'item' => 1, 'type' => $cancellation, 'status' => CancellationStatus::REJECTED],
                ['uid' => 4, 'pid' => 105, 'item' => 1, 'type' => $return, 'status' => ReturnStatus::ACCEPTED],
                ['uid' => 5, 'pid' => 105, 'item' => 1, 'type' => $return, 'status' => ReturnStatus::RECEIVED],
                ['uid' => 6, 'pid' => 105, 'item' => 1, 'type' => $return, 'status' => ReturnStatus::REJECTED],
                ['uid' => 7, 'pid' => 105, 'item' => 1, 'type' => $cancellation, 'status' => CancellationStatus::ACCEPTED, 'deleted' => 1],
                ['uid' => 8, 'pid' => 105, 'item' => 2, 'type' => $cancellation, 'status' => CancellationStatus::ACCEPTED],
            ],
            'tx_cart_domain_model_order_return_product' => [
                ['uid' => 1, 'pid' => 105, 'order_return' => 1, 'order_product' => 11, 'count' => 1],
                ['uid' => 2, 'pid' => 105, 'order_return' => 2, 'order_product' => 13, 'count' => 1],
                ['uid' => 3, 'pid' => 105, 'order_return' => 3, 'order_product' => 11, 'count' => 1],
                ['uid' => 4, 'pid' => 105, 'order_return' => 4, 'order_product' => 12, 'count' => 1],
                ['uid' => 5, 'pid' => 105, 'order_return' => 5, 'order_product' => 11, 'count' => 1],
                ['uid' => 6, 'pid' => 105, 'order_return' => 6, 'order_product' => 12, 'count' => 1],
                ['uid' => 7, 'pid' => 105, 'order_return' => 7, 'order_product' => 11, 'count' => 1],
                ['uid' => 8, 'pid' => 105, 'order_return' => 8, 'order_product' => 21, 'count' => 1],
            ],
        ]);
        $this->getConnectionPool()
            ->getConnectionForTable('tx_cart_domain_model_order_product')
            ->update('tx_cart_domain_model_order_product', ['cancelable' => 0, 'returnable' => 0], ['uid' => 12])
        ;

        self::assertSame(
            [
                11 => [true, true, 1, 1, 1, 0, 2],
                12 => [false, false, 0, 0, 1, 1, 1],
                13 => [true, true, 1, 0, 0, 0, 0],
            ],
            array_map(
                static fn (OrderProductQuantity $orderProductQuantity): array => [
                    $orderProductQuantity->isCancelable,
                    $orderProductQuantity->isReturnable,
                    $orderProductQuantity->countInUnrejectedCancellations,
                    $orderProductQuantity->canceledCount,
                    $orderProductQuantity->countInUnrejectedReturns,
                    $orderProductQuantity->returnedCount,
                    $orderProductQuantity->getCountAvailableForCancellation(),
                ],
                iterator_to_array($this->subject->calculateForOrderItem(1))
            )
        );
    }

    #[Test]
    public function calculateForOrderItemReturnsNothingForAnOrderWithoutProducts(): void
    {
        self::assertCount(0, $this->subject->calculateForOrderItem(99));
    }
}
