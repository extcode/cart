<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use ArrayObject;
use Closure;
use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductRestocker;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturn;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProduct;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnRepository;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Fulfillment\RestockProduct;
use Extcode\Cart\Domain\Order\Fulfillment\ReturnStatus;
use Extcode\Cart\Event\Order\RestockOrderProductsEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(OrderProductRestocker::class)]
final class OrderProductRestockerTest extends FunctionalTestCase
{
    use TestingFramework;

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    /**
     * @var ArrayObject<int, RestockOrderProductsEvent>
     */
    private ArrayObject $events;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/Fixtures/OrderWithProducts.php');
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_cart_domain_model_order_product');
        $connection->update('tx_cart_domain_model_order_product', ['product_type' => 'CartProducts', 'product_id' => 4], ['uid' => 11]);
        $connection->update('tx_cart_domain_model_order_product', ['product_type' => 'CartEvents', 'product_id' => 5, 'be_variant_identifier' => 'Extcode\\CartEvents\\Domain\\Model\\PriceCategory-7'], ['uid' => 12]);

        $this->events = new ArrayObject();
        $events = $this->events;
        $this->addRestockListener(static function (RestockOrderProductsEvent $event) use ($events): void {
            $events->append($event);
        });
    }

    #[Test]
    public function acceptingAReturnRestocksItsProductsWithTheRestockFlag(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::RECEIVED, [
            new OrderReturnProduct(orderProductUid: 11, count: 2, isRestocked: true, condition: ItemCondition::New),
            new OrderReturnProduct(orderProductUid: 12, count: 1, isRestocked: false, condition: ItemCondition::Damaged),
        ]);

        $result = $this->getOrderReturnStatusChangeService()->change($orderReturn, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

        self::assertSame([], $result->orderReturnStatusChange->errors);
        $event = $this->getOnlyRestockEvent();
        self::assertSame($orderReturn->uid, $event->getOrderReturn()->uid);
        self::assertSame(ReturnStatus::ACCEPTED, $event->getOrderReturn()->status);
        self::assertEquals(
            [new RestockProduct(11, 2, 'CartProducts', 4, '', 'book', ItemCondition::New)],
            $event->getRestockProducts()
        );
    }

    #[Test]
    public function acceptingACancellationRestocksTheStoredProductsAlthoughTheGivenCancellationHasNone(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Cancellation, CancellationStatus::REQUESTED, [
            new OrderReturnProduct(orderProductUid: 12, count: 1, isRestocked: true),
        ]);
        $orderReturnWithoutProducts = new OrderReturn(1, OrderReturnType::Cancellation, CancellationStatus::REQUESTED, uid: $orderReturn->uid);

        $this->getOrderReturnStatusChangeService()->change($orderReturnWithoutProducts, CancellationStatus::ACCEPTED, CancellationStatus::REQUESTED);

        self::assertEquals(
            [new RestockProduct(12, 1, 'CartEvents', 5, 'Extcode\\CartEvents\\Domain\\Model\\PriceCategory-7', 'mug', null)],
            $this->getOnlyRestockEvent()->getRestockProducts()
        );
    }

    #[Test]
    public function creatingAnAcceptedCancellationRestocksItsProducts(): void
    {
        $result = $this->getOrderReturnCreationService()->create(new OrderReturn(
            1,
            OrderReturnType::Cancellation,
            CancellationStatus::ACCEPTED,
            [new OrderReturnProduct(orderProductUid: 11, count: 1, isRestocked: true)]
        ));

        self::assertTrue($result->isCreated());
        $event = $this->getOnlyRestockEvent();
        self::assertSame($result->orderReturn?->uid, $event->getOrderReturn()->uid);
        self::assertSame(11, $event->getRestockProducts()[0]->orderProductUid);
    }

    #[Test]
    public function nothingIsRestockedBeforeTheCancellationOrReturnIsAccepted(): void
    {
        $this->getOrderReturnCreationService()->create(new OrderReturn(
            1,
            OrderReturnType::Cancellation,
            CancellationStatus::REQUESTED,
            [new OrderReturnProduct(orderProductUid: 11, count: 1, isRestocked: true)]
        ));
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::REQUESTED, [
            new OrderReturnProduct(orderProductUid: 11, count: 1, isRestocked: true),
        ]);
        $this->getOrderReturnStatusChangeService()->change($orderReturn, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED);
        $this->getOrderReturnStatusChangeService()->change($this->findOrderReturn($orderReturn->uid), ReturnStatus::REJECTED, ReturnStatus::RECEIVED);

        self::assertCount(0, $this->events);
    }

    #[Test]
    public function nothingIsRestockedWithoutProductsWithTheRestockFlag(): void
    {
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::RECEIVED, [
            new OrderReturnProduct(orderProductUid: 11, count: 1, condition: ItemCondition::Damaged),
        ]);

        $this->getOrderReturnStatusChangeService()->change($orderReturn, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

        self::assertCount(0, $this->events);
    }

    #[Test]
    public function errorsOfRestockListenersAreReturnedAndTheCancellationOrReturnStaysAccepted(): void
    {
        $this->addRestockListener(
            static function (RestockOrderProductsEvent $event): void {
                $event->addError('The variant of "' . $event->getRestockProducts()[0]->sku . '" is unknown.');
            },
            'failing'
        );
        $orderReturn = $this->addOrderReturn(OrderReturnType::Return, ReturnStatus::RECEIVED, [
            new OrderReturnProduct(orderProductUid: 11, count: 1, isRestocked: true),
        ]);

        $statusChangeResult = $this->getOrderReturnStatusChangeService()->change($orderReturn, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);
        $creationResult = $this->getOrderReturnCreationService()->create(new OrderReturn(
            1,
            OrderReturnType::Cancellation,
            CancellationStatus::ACCEPTED,
            [new OrderReturnProduct(orderProductUid: 12, count: 1, isRestocked: true)]
        ));

        self::assertSame(['The variant of "book" is unknown.'], $statusChangeResult->orderReturnStatusChange->errors);
        self::assertSame(ReturnStatus::ACCEPTED, $this->findOrderReturn($orderReturn->uid)->status);
        self::assertSame(['The variant of "mug" is unknown.'], $creationResult->errors);
        self::assertTrue($creationResult->isCreated());
    }

    /**
     * @param list<OrderReturnProduct> $products
     */
    private function addOrderReturn(OrderReturnType $type, string $status, array $products): OrderReturn
    {
        return $this->findOrderReturn($this->createOrderReturnRepository()->add(new OrderReturn(1, $type, $status, $products)));
    }

    private function findOrderReturn(int $orderReturnUid): OrderReturn
    {
        $orderReturn = $this->createOrderReturnRepository()->findByUid($orderReturnUid);
        self::assertInstanceOf(OrderReturn::class, $orderReturn);

        return $orderReturn;
    }

    private function createOrderReturnRepository(): OrderReturnRepository
    {
        return new OrderReturnRepository($this->getConnectionPool(), GeneralUtility::makeInstance(Context::class));
    }

    private function getOrderReturnStatusChangeService(): OrderReturnStatusChangeService
    {
        $orderReturnStatusChangeService = $this->get(OrderReturnStatusChangeService::class);
        self::assertInstanceOf(OrderReturnStatusChangeService::class, $orderReturnStatusChangeService);

        return $orderReturnStatusChangeService;
    }

    private function getOrderReturnCreationService(): OrderReturnCreationService
    {
        $orderReturnCreationService = $this->get(OrderReturnCreationService::class);
        self::assertInstanceOf(OrderReturnCreationService::class, $orderReturnCreationService);

        return $orderReturnCreationService;
    }

    private function getOnlyRestockEvent(): RestockOrderProductsEvent
    {
        self::assertCount(1, $this->events);
        $event = $this->events[0];
        self::assertInstanceOf(RestockOrderProductsEvent::class, $event);

        return $event;
    }

    private function addRestockListener(Closure $listener, string $name = 'recording'): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . $name;
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener(RestockOrderProductsEvent::class, $identifier);
    }
}
