<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Reversal;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use ArrayObject;
use Closure;
use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\OrderProductRestocker;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\RestockProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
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

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderWithProducts.php');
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
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::RECEIVED, [
            new ReversalProduct(orderProductUid: 11, count: 2, isRestocked: true, condition: ItemCondition::New),
            new ReversalProduct(orderProductUid: 12, count: 1, isRestocked: false, condition: ItemCondition::Damaged),
        ]);

        $result = $this->getReversalStatusChangeService()->change($reversal, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

        self::assertSame([], $result->reversalStatusChange->errors);
        $event = $this->getOnlyRestockEvent();
        self::assertSame($reversal->uid, $event->getReversal()->uid);
        self::assertSame(ReturnStatus::ACCEPTED, $event->getReversal()->status);
        self::assertEquals(
            [new RestockProduct(11, 2, 'CartProducts', 4, '', 'book', ItemCondition::New)],
            $event->getRestockProducts()
        );
    }

    #[Test]
    public function acceptingACancellationRestocksTheStoredProductsAlthoughTheGivenCancellationHasNone(): void
    {
        $reversal = $this->addReversal(ReversalType::Cancellation, CancellationStatus::REQUESTED, [
            new ReversalProduct(orderProductUid: 12, count: 1, isRestocked: true),
        ]);
        $reversalWithoutProducts = new Reversal(1, ReversalType::Cancellation, CancellationStatus::REQUESTED, uid: $reversal->uid);

        $this->getReversalStatusChangeService()->change($reversalWithoutProducts, CancellationStatus::ACCEPTED, CancellationStatus::REQUESTED);

        self::assertEquals(
            [new RestockProduct(12, 1, 'CartEvents', 5, 'Extcode\\CartEvents\\Domain\\Model\\PriceCategory-7', 'mug', null)],
            $this->getOnlyRestockEvent()->getRestockProducts()
        );
    }

    #[Test]
    public function creatingAnAcceptedCancellationRestocksItsProducts(): void
    {
        $result = $this->getReversalCreationService()->create(new Reversal(
            1,
            ReversalType::Cancellation,
            CancellationStatus::ACCEPTED,
            [new ReversalProduct(orderProductUid: 11, count: 1, isRestocked: true)]
        ));

        self::assertTrue($result->isCreated());
        $event = $this->getOnlyRestockEvent();
        self::assertSame($result->reversal?->uid, $event->getReversal()->uid);
        self::assertSame(11, $event->getRestockProducts()[0]->orderProductUid);
    }

    #[Test]
    public function nothingIsRestockedBeforeTheCancellationOrReturnIsAccepted(): void
    {
        $this->getReversalCreationService()->create(new Reversal(
            1,
            ReversalType::Cancellation,
            CancellationStatus::REQUESTED,
            [new ReversalProduct(orderProductUid: 11, count: 1, isRestocked: true)]
        ));
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::REQUESTED, [
            new ReversalProduct(orderProductUid: 11, count: 1, isRestocked: true),
        ]);
        $this->getReversalStatusChangeService()->change($reversal, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED);
        $this->getReversalStatusChangeService()->change($this->findReversal($reversal->uid), ReturnStatus::REJECTED, ReturnStatus::RECEIVED);

        self::assertCount(0, $this->events);
    }

    #[Test]
    public function nothingIsRestockedWithoutProductsWithTheRestockFlag(): void
    {
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::RECEIVED, [
            new ReversalProduct(orderProductUid: 11, count: 1, condition: ItemCondition::Damaged),
        ]);

        $this->getReversalStatusChangeService()->change($reversal, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);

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
        $reversal = $this->addReversal(ReversalType::Return, ReturnStatus::RECEIVED, [
            new ReversalProduct(orderProductUid: 11, count: 1, isRestocked: true),
        ]);

        $statusChangeResult = $this->getReversalStatusChangeService()->change($reversal, ReturnStatus::ACCEPTED, ReturnStatus::RECEIVED);
        $creationResult = $this->getReversalCreationService()->create(new Reversal(
            1,
            ReversalType::Cancellation,
            CancellationStatus::ACCEPTED,
            [new ReversalProduct(orderProductUid: 12, count: 1, isRestocked: true)]
        ));

        self::assertSame(['The variant of "book" is unknown.'], $statusChangeResult->reversalStatusChange->errors);
        self::assertSame(ReturnStatus::ACCEPTED, $this->findReversal($reversal->uid)->status);
        self::assertSame(['The variant of "mug" is unknown.'], $creationResult->errors);
        self::assertTrue($creationResult->isCreated());
    }

    /**
     * @param list<ReversalProduct> $products
     */
    private function addReversal(ReversalType $type, string $status, array $products): Reversal
    {
        return $this->findReversal($this->createReversalRepository()->add(new Reversal(1, $type, $status, $products)));
    }

    private function findReversal(int $reversalUid): Reversal
    {
        $reversal = $this->createReversalRepository()->findByUid($reversalUid);
        self::assertInstanceOf(Reversal::class, $reversal);

        return $reversal;
    }

    private function createReversalRepository(): ReversalRepository
    {
        return new ReversalRepository($this->getConnectionPool(), GeneralUtility::makeInstance(Context::class));
    }

    private function getReversalStatusChangeService(): ReversalStatusChangeService
    {
        $reversalStatusChangeService = $this->get(ReversalStatusChangeService::class);
        self::assertInstanceOf(ReversalStatusChangeService::class, $reversalStatusChangeService);

        return $reversalStatusChangeService;
    }

    private function getReversalCreationService(): ReversalCreationService
    {
        $reversalCreationService = $this->get(ReversalCreationService::class);
        self::assertInstanceOf(ReversalCreationService::class, $reversalCreationService);

        return $reversalCreationService;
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
