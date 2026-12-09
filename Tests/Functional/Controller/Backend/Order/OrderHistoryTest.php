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
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProductChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalStatusChangeService;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentCreationService;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Tests\Functional\Domain\Order\History\OrderChangeContextTrait;
use PHPUnit\Framework\Attributes\Test;

final class OrderHistoryTest extends AbstractOrderStatusTestCase
{
    use OrderChangeContextTrait;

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
        $reversalCreationService = $this->get(ReversalCreationService::class);
        self::assertInstanceOf(ReversalCreationService::class, $reversalCreationService);
        $reversalStatusChangeService = $this->get(ReversalStatusChangeService::class);
        self::assertInstanceOf(ReversalStatusChangeService::class, $reversalStatusChangeService);
        $orderChangeRepository = $this->get(OrderChangeRepository::class);
        self::assertInstanceOf(OrderChangeRepository::class, $orderChangeRepository);

        $shipmentCreationService->create(
            new Shipment(1, ShipmentStatus::SHIPPED, [new ShipmentProduct(11, 2)], 'DHL', '00340434161094042557', shippedDate: new DateTimeImmutable()),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );
        $reversalCreationService->create(
            new Reversal(1, ReversalType::Cancellation, CancellationStatus::REQUESTED, [new ReversalProduct(12, 1)], overrideReason: 'Agreed by phone'),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );
        $reversal = $reversalCreationService->create(
            new Reversal(1, ReversalType::Return, ReturnStatus::REQUESTED, [new ReversalProduct(11, 1)], 'Broken on arrival', 'R-1'),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        )->reversal;
        self::assertInstanceOf(Reversal::class, $reversal);
        $reversalStatusChangeService->change($reversal, ReturnStatus::RECEIVED, ReturnStatus::REQUESTED, context: $this->createOrderChangeContext(OrderChangeSource::Backend));
        $reversalProductChangeService = $this->get(ReversalProductChangeService::class);
        self::assertInstanceOf(ReversalProductChangeService::class, $reversalProductChangeService);
        $reversalProduct = $reversal->products[0];
        $reversalProductChangeService->change(
            $reversal,
            [new ReversalProduct(11, 1, isRestocked: true, condition: ItemCondition::Used, uid: $reversalProduct->uid)],
            ReturnStatus::RECEIVED,
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );
        // e.g. written by another extension
        $orderChangeRepository->add(
            new OrderChange(1, 'invoice_status', 'open', 'sent', new DateTimeImmutable(), OrderChangeSource::Cli, subject: 'invoice:7')
        );

        $refundCreationService = $this->get(RefundCreationService::class);
        self::assertInstanceOf(RefundCreationService::class, $refundCreationService);
        $refundCreationService->create(
            new Refund(1, RefundStatus::PENDING, [new RefundLine(RefundLineType::Free, 5.0, 4.20, 0.80, 1, 'Goodwill')], creditNoteNumber: 'CN-1'),
            context: $this->createOrderChangeContext(OrderChangeSource::Backend)
        );

        $html = self::normalizeWhitespace((string) self::dispatchShowAction(1)->getBody());

        preg_match_all('/<tr> <td>[^<]*<\/td> <td>([^<]*)<\/td> <td>(.*?)<\/td> <td>[^<]*<\/td> <td>[^<]*<\/td> <td>[^<]*<\/td> <\/tr>/', $html, $rowMatches, PREG_SET_ORDER);
        self::assertSame(
            [
                ['invoice_status', ['invoice:7']],
                ['Refund status', ['Refund CN-1', 'Amount: 5.00']],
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

    #[Test]
    public function theOrderHistoryShowsRefundsViaThePaymentProvider(): void
    {
        $orderChangeRepository = $this->get(OrderChangeRepository::class);
        self::assertInstanceOf(OrderChangeRepository::class, $orderChangeRepository);
        $orderChangeRepository->add(new OrderChange(
            1,
            OrderChangeType::REFUND_EXECUTION,
            '',
            'failed',
            new DateTimeImmutable('2026-12-07 10:00:00'),
            OrderChangeSource::Backend,
            subject: 'refund:9',
            data: ['refundProvider' => 'paypal', 'reason' => 'Insufficient funds', 'gross' => 5.0],
        ));
        $orderChangeRepository->add(new OrderChange(
            1,
            OrderChangeType::REFUND_STATUS,
            '',
            RefundStatus::REFUNDED,
            new DateTimeImmutable('2026-12-07 11:00:00'),
            OrderChangeSource::Api,
            initiator: 'cart_paypal',
            subject: 'refund:10',
            data: ['gross' => 120.0, 'reported' => true, 'paidAmountExceeded' => true],
        ));

        $html = self::normalizeWhitespace((string) self::dispatchShowAction(1)->getBody());

        preg_match_all('/<tr> <td>[^<]*<\/td> <td>([^<]*)<\/td> <td>(.*?)<\/td> <td>[^<]*<\/td> <td>([^<]*)<\/td> <td>[^<]*<\/td> <\/tr>/', $html, $rowMatches, PREG_SET_ORDER);
        self::assertSame(
            [
                ['Refund status', ['refund:10', 'Amount: 120.00', 'Reported by the payment provider', 'The refunds exceed the paid amount.'], 'refunded'],
                ['Refund via payment provider', ['refund:9', 'Payment provider: paypal', 'Reason: Insufficient funds', 'Amount: 5.00'], 'failed'],
            ],
            array_map(
                static function (array $rowMatch): array {
                    preg_match_all('/<li>([^<]*)<\/li>/', $rowMatch[2], $detailMatches);

                    return [$rowMatch[1], $detailMatches[1], trim($rowMatch[3])];
                },
                $rowMatches
            )
        );
    }
}
