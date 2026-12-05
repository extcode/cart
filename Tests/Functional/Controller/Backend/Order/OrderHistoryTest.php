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
use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturn;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProduct;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnProductChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Domain\Order\Fulfillment\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentProduct;
use Extcode\Cart\Domain\Order\Fulfillment\ShipmentStatus;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use PHPUnit\Framework\Attributes\Test;

final class OrderHistoryTest extends AbstractOrderStatusTestCase
{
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
                ['uid' => 12, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'sku' => 'mug', 'title' => 'Mug', 'count' => 1, 'shippable' => 1, 'cancelable' => 0, 'tax_class' => 1],
            ],
        ]);
    }

    #[Test]
    public function theOrderHistoryShowsWhatWasChanged(): void
    {
        $shipmentCreationService = $this->get(ShipmentCreationService::class);
        self::assertInstanceOf(ShipmentCreationService::class, $shipmentCreationService);
        $orderReturnCreationService = $this->get(OrderReturnCreationService::class);
        self::assertInstanceOf(OrderReturnCreationService::class, $orderReturnCreationService);
        $orderReturnStatusChangeService = $this->get(OrderReturnStatusChangeService::class);
        self::assertInstanceOf(OrderReturnStatusChangeService::class, $orderReturnStatusChangeService);
        $orderChangeRepository = $this->get(OrderChangeRepository::class);
        self::assertInstanceOf(OrderChangeRepository::class, $orderChangeRepository);

        $shipmentCreationService->create(
            new Shipment(1, ShipmentStatus::SHIPPED, [new ShipmentProduct(11, 2)], 'DHL', '00340434161094042557', shippedDate: new DateTimeImmutable()),
            source: OrderChangeSource::Backend
        );
        $orderReturnCreationService->create(
            new OrderReturn(1, OrderReturnType::Cancellation, CancellationStatus::REQUESTED, [new OrderReturnProduct(12, 1)], overrideReason: 'Agreed by phone'),
            source: OrderChangeSource::Backend
        );
        $orderReturn = $orderReturnCreationService->create(
            new OrderReturn(1, OrderReturnType::Return, ReturnStatus::REQUESTED, [new OrderReturnProduct(11, 1)], 'Broken on arrival', 'R-1'),
            source: OrderChangeSource::Backend
        )->orderReturn;
        self::assertInstanceOf(OrderReturn::class, $orderReturn);
        $orderReturnStatusChangeService->change($orderReturn, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED, source: OrderChangeSource::Backend);
        $orderReturnProductChangeService = $this->get(OrderReturnProductChangeService::class);
        self::assertInstanceOf(OrderReturnProductChangeService::class, $orderReturnProductChangeService);
        $orderReturnProduct = $orderReturn->products[0];
        $orderReturnProductChangeService->change(
            $orderReturn,
            [new OrderReturnProduct(11, 1, isRestocked: true, condition: ItemCondition::Used, uid: $orderReturnProduct->uid)],
            ReturnStatus::RECEIVED,
            source: OrderChangeSource::Backend
        );
        // e.g. written by another extension
        $orderChangeRepository->add(
            new OrderChange(1, 'invoice_status', 'open', 'sent', new DateTimeImmutable(), OrderChangeSource::Cli, subject: 'invoice:7')
        );

        $html = self::normalizeWhitespace((string) self::dispatchShowAction(1)->getBody());

        preg_match_all('/<tr> <td>[^<]*<\/td> <td>([^<]*)<\/td> <td>(.*?)<\/td> <td>[^<]*<\/td> <td>[^<]*<\/td> <td>[^<]*<\/td> <\/tr>/', $html, $rowMatches, PREG_SET_ORDER);
        self::assertSame(
            [
                ['invoice_status', ['invoice:7']],
                ['Condition and restocking', ['Return R-1', '1 × Book (used, restock)']],
                ['Return status', ['Return R-1']],
                ['Return status', ['Return R-1', 'Reason: Broken on arrival', '1 × Book']],
                ['Cancellation status', ['Cancellation #1', '1 × Mug', 'Veto: A product is not cancelable.', 'Override reason: Agreed by phone']],
                ['Shipping status', []],
                ['Shipment status', ['Shipment #1 (DHL, 00340434161094042557)', '2 × Book']],
            ],
            array_map(
                static function (array $rowMatch): array {
                    preg_match_all('/<li>([^<]*)<\/li>/', $rowMatch[2], $detailMatches);

                    return [$rowMatch[1], $detailMatches[1]];
                },
                $rowMatches
            )
        );
    }
}
