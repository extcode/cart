<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\History;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\Shipment;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentRepository;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\ServiceType;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * The changes of an order prepared for the order history in the order
 * details of the backend module.
 */
final readonly class OrderHistoryService
{
    private const LANGUAGE_KEY_PREFIX = 'tx_cart.backend.order.history.';

    private const ORDER_PRODUCT_TABLE_NAME = 'tx_cart_domain_model_order_product';

    public function __construct(
        private OrderChangeRepository $orderChangeRepository,
        private OrderStatusRegistry $orderStatusRegistry,
        private ShipmentRepository $shipmentRepository,
        private ReversalRepository $reversalRepository,
        private RefundRepository $refundRepository,
        private ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @return list<array{date: DateTimeImmutable, type: string, details: list<string>, oldValue: string, newValue: string, user: string}> the latest change first
     */
    public function getEntries(int $orderItemUid): array
    {
        $orderChanges = $this->orderChangeRepository->findByOrderItem($orderItemUid);

        $hasDetails = array_filter(
            $orderChanges,
            static fn (OrderChange $orderChange): bool => $orderChange->subject !== '' || $orderChange->data !== []
        ) !== [];
        $subjects = $hasDetails ? $this->findSubjects($orderItemUid) : [];
        $orderProductTitles = $hasDetails ? $this->findOrderProductTitles($orderItemUid) : [];

        return array_map(
            fn (OrderChange $orderChange): array => [
                'date' => $orderChange->date,
                'type' => self::translate('type.' . $orderChange->type) ?? $orderChange->type,
                'details' => self::getDetails($orderChange, $subjects[$orderChange->subject] ?? null, $orderProductTitles),
                'oldValue' => $this->getValueLabel($orderChange->type, $orderChange->oldValue),
                'newValue' => $this->getValueLabel($orderChange->type, $orderChange->newValue),
                'user' => self::getUser($orderChange),
            ],
            $orderChanges
        );
    }

    /**
     * @return array<string, Refund|Reversal|Shipment> by the subject of their order changes
     */
    private function findSubjects(int $orderItemUid): array
    {
        $subjects = [];
        foreach ($this->shipmentRepository->findByOrderItem($orderItemUid) as $shipment) {
            $subjects[$shipment->getOrderChangeSubject()] = $shipment;
        }
        foreach ($this->reversalRepository->findByOrderItem($orderItemUid) as $reversal) {
            $subjects[$reversal->getOrderChangeSubject()] = $reversal;
        }
        foreach ($this->refundRepository->findByOrderItem($orderItemUid) as $refund) {
            $subjects[$refund->getOrderChangeSubject()] = $refund;
        }

        return $subjects;
    }

    /**
     * @return array<int, string>
     */
    private function findOrderProductTitles(int $orderItemUid): array
    {
        $rows = $this->connectionPool->getConnectionForTable(self::ORDER_PRODUCT_TABLE_NAME)
            ->select(['uid', 'title'], self::ORDER_PRODUCT_TABLE_NAME, ['item' => $orderItemUid])
            ->fetchAllAssociative()
        ;

        $titles = [];
        foreach ($rows as $row) {
            $titles[self::toInt($row['uid'] ?? 0)] = self::toString($row['title'] ?? '');
        }

        return $titles;
    }

    /**
     * @param array<int, string> $orderProductTitles
     *
     * @return list<string>
     */
    private static function getDetails(OrderChange $orderChange, null|Refund|Reversal|Shipment $subject, array $orderProductTitles): array
    {
        $details = [];
        if ($subject !== null) {
            $details[] = self::getSubjectLabel($subject);
        } elseif ($orderChange->subject !== '') {
            // e.g. the record was deleted or the subject was written by another extension
            $details[] = $orderChange->subject;
        }

        if ($orderChange->type === OrderChangeType::SHIPPING_LABEL) {
            $details[] = self::getShippingLabelDetails($orderChange);
        }

        $isCreation = $orderChange->oldValue === '' && $orderChange->newValue !== '';
        if ($isCreation && $subject instanceof Reversal && $subject->reason !== '') {
            $details[] = self::translate('details.reason', [$subject->reason]) ?? $subject->reason;
        }

        $products = $orderChange->data['products'] ?? [];
        foreach (is_array($products) ? $products : [] as $product) {
            if (!is_array($product)) {
                continue;
            }
            $orderProductUid = self::toInt($product['orderProduct'] ?? 0);
            $details[] = self::toInt($product['count'] ?? 0) . ' × ' . ($orderProductTitles[$orderProductUid] ?? '#' . $orderProductUid)
                . self::getConditionAndRestockLabel($product);
        }

        $textDetails = [
            'refundProvider' => 'details.refund_provider',
            'transactionId' => 'details.transaction_id',
            'reason' => 'details.reason',
            'vetoReason' => 'details.veto_reason',
            'overrideReason' => 'details.override_reason',
        ];
        foreach ($textDetails as $dataKey => $languageKey) {
            $value = self::toString($orderChange->data[$dataKey] ?? '');
            if ($value !== '') {
                $details[] = self::translate($languageKey, [$value]) ?? $value;
            }
        }
        $gross = $orderChange->data['gross'] ?? null;
        if (is_float($gross) || is_int($gross)) {
            $amount = number_format((float) $gross, 2, '.', '');
            $details[] = self::translate('details.amount', [$amount]) ?? $amount;
        }
        if (($orderChange->data['correction'] ?? false) === true) {
            $details[] = self::translate('details.correction') ?? 'correction';
        }
        if (($orderChange->data['reported'] ?? false) === true) {
            $details[] = self::translate('details.reported') ?? 'reported';
        }
        if (($orderChange->data['paidAmountExceeded'] ?? false) === true) {
            $details[] = self::translate('details.paid_amount_exceeded') ?? 'paid amount exceeded';
        }

        return $details;
    }

    /**
     * @param array<array-key, mixed> $product
     */
    private static function getConditionAndRestockLabel(array $product): string
    {
        if (!array_key_exists('restock', $product)) {
            return '';
        }

        $labels = [];
        $condition = ItemCondition::tryFrom(self::toString($product['condition'] ?? ''));
        if ($condition !== null) {
            $labels[] = LocalizationUtility::translate(
                'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf:tx_cart_domain_model_order_reversal_product.item_condition.' . $condition->value
            ) ?? $condition->value;
        }
        $restockKey = $product['restock'] === true ? 'details.restock' : 'details.no_restock';
        $labels[] = self::translate($restockKey) ?? $restockKey;

        return ' (' . implode(', ', $labels) . ')';
    }

    private static function getSubjectLabel(Refund|Reversal|Shipment $subject): string
    {
        if ($subject instanceof Refund) {
            $identifier = $subject->creditNoteNumber === '' ? '#' . $subject->uid : $subject->creditNoteNumber;

            return self::translate('subject.refund', [$identifier]) ?? $identifier;
        }

        if ($subject instanceof Shipment) {
            $carrier = implode(', ', array_filter([$subject->carrier, $subject->trackingNumber], static fn (string $value): bool => $value !== ''));
            $identifier = '#' . $subject->uid . ($carrier === '' ? '' : ' (' . $carrier . ')');

            return self::translate('subject.shipment', [$identifier]) ?? $identifier;
        }

        $identifier = $subject->returnNumber === '' ? '#' . $subject->uid : $subject->returnNumber;
        $languageKey = $subject->type === ReversalType::Cancellation ? 'subject.cancellation' : 'subject.return';

        return self::translate($languageKey, [$identifier]) ?? $identifier;
    }

    private static function toInt(mixed $value): int
    {
        return is_int($value) || is_string($value) ? (int) $value : 0;
    }

    private static function toString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function getShippingLabelDetails(OrderChange $orderChange): string
    {
        $labelType = self::toString($orderChange->data['labelType'] ?? '');
        $carrierAndTrackingNumber = implode(' ', array_filter(
            [self::toString($orderChange->data['carrier'] ?? ''), self::toString($orderChange->data['trackingNumber'] ?? '')],
            static fn (string $value): bool => $value !== ''
        ));

        return (self::translate('shipping_label.type.' . $labelType) ?? $labelType) . ': ' . $carrierAndTrackingNumber;
    }

    private function getValueLabel(string $type, string $value): string
    {
        if ($type === OrderChangeType::SHIPPING_LABEL) {
            return $value === '' ? '' : (self::translate('shipping_label.status.' . $value) ?? $value);
        }

        $serviceType = match ($type) {
            OrderChangeType::PAYMENT_STATUS => ServiceType::Payment,
            OrderChangeType::SHIPPING_STATUS => ServiceType::Shipping,
            OrderChangeType::SHIPMENT_STATUS => ServiceType::Shipment,
            OrderChangeType::CANCELLATION_STATUS => ServiceType::Cancellation,
            OrderChangeType::RETURN_STATUS => ServiceType::Return,
            OrderChangeType::REFUND_STATUS => ServiceType::Refund,
            default => null,
        };
        if ($type === OrderChangeType::REFUND_EXECUTION && $value !== '') {
            return self::translate('refund_execution.' . $value) ?? $value;
        }
        if ($serviceType === null) {
            return $value;
        }

        return $this->orderStatusRegistry->getStatus($serviceType, $value)?->getLocalizedLabel() ?? $value;
    }

    /**
     * The name of the backend user, otherwise the initiator with the source,
     * e.g. "cart_paypal (API)", otherwise the source, e.g. "Command line".
     */
    private static function getUser(OrderChange $orderChange): string
    {
        if ($orderChange->backendUser > 0) {
            $backendUser = BackendUtility::getRecord('be_users', $orderChange->backendUser, 'username,realName');
            if (is_array($backendUser)) {
                $realName = $backendUser['realName'] ?? '';
                $username = $backendUser['username'] ?? '';

                return is_string($realName) && $realName !== '' ? $realName : (is_string($username) ? $username : '');
            }
        }

        $source = $orderChange->source === null
            ? ''
            : self::translate('source.' . $orderChange->source->value) ?? $orderChange->source->value;

        return match (true) {
            $orderChange->initiator === '' => $source,
            $source === '' => $orderChange->initiator,
            default => $orderChange->initiator . ' (' . $source . ')',
        };
    }

    /**
     * @param list<string> $arguments
     */
    private static function translate(string $key, array $arguments = []): ?string
    {
        return LocalizationUtility::translate(self::LANGUAGE_KEY_PREFIX . $key, 'Cart', $arguments === [] ? null : $arguments);
    }
}
