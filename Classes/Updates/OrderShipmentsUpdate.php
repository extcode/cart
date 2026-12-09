<?php

declare(strict_types=1);

namespace Extcode\Cart\Updates;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\RemainingShipmentFactory;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\ChattyInterface;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\RepeatableInterface;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * Repeatable, because the feature toggle can be enabled long after the update
 * of cart; a wizard marked as done would not be offered then.
 *
 * Upgrade wizards are kept for two TYPO3 major versions, so an update can
 * skip one major version of cart.
 *
 * TODO: 13.0.0 Run once without the feature toggle if the order fulfillment becomes the default.
 * TODO: 14.0.0 Remove the upgrade wizard if the feature toggle is gone.
 *
 * @internal
 */
#[UpgradeWizard(OrderShipmentsUpdate::IDENTIFIER)]
final class OrderShipmentsUpdate implements ChattyInterface, RepeatableInterface, UpgradeWizardInterface
{
    public const IDENTIFIER = 'extcodeCartOrderShipments';

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    private const ORDER_SHIPPING_TABLE_NAME = 'tx_cart_domain_model_order_shipping';

    private const ORDER_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_product';

    private OutputInterface $output;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Features $features,
        private readonly RemainingShipmentFactory $remainingShipmentFactory,
        private readonly ShipmentRepository $shipmentRepository,
        private readonly OrderChangeRepository $orderChangeRepository,
        private readonly OrderChangeContextFactory $orderChangeContextFactory,
    ) {
        $this->output = new NullOutput();
    }

    public function setOutput(OutputInterface $output): void
    {
        $this->output = $output;
    }

    public function getTitle(): string
    {
        return 'Cart: Create shipments for shipped orders';
    }

    public function getDescription(): string
    {
        return 'Creates one shipment with all shippable products for every order with the shipping status "shipped"'
            . ' and no shipments, so the shipping status derived from the shipments stays "shipped".'
            . ' Only offered with the feature toggle "' . FeatureToggle::NAME . '" enabled.';
    }

    public function getPrerequisites(): array
    {
        return [
            DatabaseUpdatedPrerequisite::class,
        ];
    }

    public function updateNecessary(): bool
    {
        return $this->features->isFeatureEnabled(FeatureToggle::NAME)
            && $this->findShippedOrderItemsWithoutShipments() !== [];
    }

    public function executeUpdate(): bool
    {
        $createdShipments = 0;
        foreach ($this->findShippedOrderItemsWithoutShipments() as $orderItemUid) {
            $shipment = $this->remainingShipmentFactory->createWithAllCountsAvailableForShipment(
                $orderItemUid,
                ShipmentStatus::SHIPPED
            );
            if ($shipment === null) {
                $this->output->writeln(
                    sprintf('Skipped order item %d: it has no shippable products.', $orderItemUid)
                );
                continue;
            }

            $this->addShipment($shipment, $this->findShippedDate($orderItemUid));
            $createdShipments++;
        }

        $this->output->writeln(sprintf('Created %d shipment(s).', $createdShipments));

        return true;
    }

    private function addShipment(Shipment $shipment, ?DateTimeImmutable $shippedDate): void
    {
        $shipment = new Shipment(
            orderItemUid: $shipment->orderItemUid,
            status: $shipment->status,
            products: $shipment->products,
            shippedDate: $shippedDate,
        );

        $this->connectionPool->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)->transactional(
            function () use ($shipment): void {
                $context = $this->orderChangeContextFactory->withSource(
                    Environment::isCli() ? OrderChangeSource::Cli : OrderChangeSource::Backend,
                    self::IDENTIFIER
                );
                $shipmentUid = $this->shipmentRepository->add($shipment);
                $this->orderChangeRepository->add(
                    new OrderChange(
                        orderItem: $shipment->orderItemUid,
                        type: OrderChangeType::SHIPMENT_STATUS,
                        oldValue: '',
                        newValue: $shipment->status,
                        date: $context->date,
                        source: $context->source,
                        backendUser: $context->backendUserUid,
                        initiator: $context->initiator,
                        subject: 'shipment:' . $shipmentUid,
                        data: [
                            'products' => array_map(
                                static fn (ShipmentProduct $shipmentProduct): array => [
                                    'orderProduct' => $shipmentProduct->orderProductUid,
                                    'count' => $shipmentProduct->count,
                                ],
                                $shipment->products
                            ),
                        ],
                    )
                );
            }
        );
    }

    /**
     * The date of the latest change of the shipping status to "shipped", null
     * if the order history does not know it, e.g. for orders older than the
     * history.
     */
    private function findShippedDate(int $orderItemUid): ?DateTimeImmutable
    {
        foreach ($this->orderChangeRepository->findByOrderItem($orderItemUid) as $orderChange) {
            if ($orderChange->type === OrderChangeType::SHIPPING_STATUS && $orderChange->newValue === ShippingStatus::SHIPPED) {
                return $orderChange->date;
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function findShippedOrderItemsWithoutShipments(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_ITEM_TABLE_NAME);
        $rows = $queryBuilder
            ->select('item.uid')
            ->distinct()
            ->from(self::ORDER_ITEM_TABLE_NAME, 'item')
            ->join(
                'item',
                self::ORDER_SHIPPING_TABLE_NAME,
                'shipping',
                $queryBuilder->expr()->eq('shipping.item', $queryBuilder->quoteIdentifier('item.uid'))
            )
            ->join(
                'item',
                self::ORDER_PRODUCT_TABLE_NAME,
                'product',
                $queryBuilder->expr()->eq('product.item', $queryBuilder->quoteIdentifier('item.uid'))
            )
            ->where(
                $queryBuilder->expr()->eq('item.shipments', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('shipping.status', $queryBuilder->createNamedParameter(ShippingStatus::SHIPPED)),
                $queryBuilder->expr()->eq('product.shippable', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
                $queryBuilder->expr()->gt('product.count', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            )
            ->orderBy('item.uid')
            ->executeQuery()
            ->fetchFirstColumn()
        ;

        return array_map(self::toInt(...), $rows);
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
