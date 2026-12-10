<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocument;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocumentType;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * @internal
 */
final readonly class ShippingLabelRepository
{
    public const TABLE_NAME = 'tx_cart_domain_model_order_shippinglabel';

    public const DOCUMENT_TABLE_NAME = 'tx_cart_domain_model_order_shippinglabel_document';

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    private const COLUMNS = [
        'uid',
        'item',
        'shipment',
        'reversal',
        'type',
        'status',
        'carrier',
        'parcel_option_title',
        'tracking_number',
        'carrier_reference',
        'crdate',
    ];

    private const DOCUMENT_COLUMNS_WITHOUT_CONTENT = [
        'uid',
        'shipping_label',
        'type',
        'media_type',
        'title',
    ];

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {
    }

    /**
     * @param list<LabelDocument> $documents
     *
     * @return int the uid of the stored label
     */
    public function add(ShippingLabel $shippingLabel, array $documents): int
    {
        $timestamp = $this->getCurrentTimestamp();
        $pid = $this->findPidOfOrderItem($shippingLabel->orderItemUid);
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $connection->insert(
            self::TABLE_NAME,
            [
                'pid' => $pid,
                'tstamp' => $timestamp,
                'crdate' => $timestamp,
                'item' => $shippingLabel->orderItemUid,
                'shipment' => $shippingLabel->shipmentUid ?? 0,
                'reversal' => $shippingLabel->reversalUid ?? 0,
                'type' => $shippingLabel->type->value,
                'status' => $shippingLabel->status->value,
                'carrier' => $shippingLabel->carrier,
                'parcel_option_title' => $shippingLabel->parcelOptionTitle,
                'tracking_number' => $shippingLabel->trackingNumber,
                'carrier_reference' => $shippingLabel->carrierReference,
                'documents' => count($documents),
            ],
            [
                'pid' => Connection::PARAM_INT,
                'tstamp' => Connection::PARAM_INT,
                'crdate' => Connection::PARAM_INT,
                'item' => Connection::PARAM_INT,
                'shipment' => Connection::PARAM_INT,
                'reversal' => Connection::PARAM_INT,
                'documents' => Connection::PARAM_INT,
            ]
        );
        $shippingLabelUid = (int) $connection->lastInsertId();

        $documentConnection = $this->connectionPool->getConnectionForTable(self::DOCUMENT_TABLE_NAME);
        foreach ($documents as $document) {
            $documentConnection->insert(
                self::DOCUMENT_TABLE_NAME,
                [
                    'pid' => $pid,
                    'tstamp' => $timestamp,
                    'crdate' => $timestamp,
                    'shipping_label' => $shippingLabelUid,
                    'type' => $document->type->value,
                    'media_type' => $document->mediaType,
                    'title' => $document->title,
                    'content' => $document->binaryContent,
                ],
                [
                    'pid' => Connection::PARAM_INT,
                    'tstamp' => Connection::PARAM_INT,
                    'crdate' => Connection::PARAM_INT,
                    'shipping_label' => Connection::PARAM_INT,
                    'content' => Connection::PARAM_LOB,
                ]
            );
        }

        return $shippingLabelUid;
    }

    public function changeStatus(int $uid, ShippingLabelStatus $status): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE_NAME)->update(
            self::TABLE_NAME,
            [
                'status' => $status->value,
                'tstamp' => $this->getCurrentTimestamp(),
            ],
            ['uid' => $uid],
            ['tstamp' => Connection::PARAM_INT]
        );
    }

    public function findByUid(int $uid): ?ShippingLabel
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $row = $queryBuilder
            ->select(...self::COLUMNS)
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative()
        ;

        return $row === false ? null : $this->mapRowsToShippingLabels([$row])[0];
    }

    /**
     * @return list<ShippingLabel> oldest first
     */
    public function findByOrderItem(int $orderItemUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $rows = $queryBuilder
            ->select(...self::COLUMNS)
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('item', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT))
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        return $this->mapRowsToShippingLabels($rows);
    }

    public function findActiveShippingLabelOfShipment(int $shipmentUid): ?ShippingLabel
    {
        return $this->findActive(ShippingLabelType::Shipping, 'shipment', $shipmentUid);
    }

    public function findActiveReturnLabelOfReversal(int $reversalUid): ?ShippingLabel
    {
        return $this->findActive(ShippingLabelType::Return, 'reversal', $reversalUid);
    }

    public function findDocument(int $documentUid): ?ShippingLabelDocument
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::DOCUMENT_TABLE_NAME);
        $row = $queryBuilder
            ->select(...self::DOCUMENT_COLUMNS_WITHOUT_CONTENT)
            ->from(self::DOCUMENT_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($documentUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative()
        ;

        return $row === false ? null : self::mapRowToDocument($row);
    }

    public function findDocumentContent(int $documentUid): ?string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::DOCUMENT_TABLE_NAME);
        $content = $queryBuilder
            ->select('content')
            ->from(self::DOCUMENT_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($documentUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne()
        ;

        if (is_resource($content)) {
            $content = stream_get_contents($content);
        }

        return is_string($content) && $content !== '' ? $content : null;
    }

    private function findActive(ShippingLabelType $type, string $column, int $uid): ?ShippingLabel
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $row = $queryBuilder
            ->select(...self::COLUMNS)
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq($column, $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('type', $queryBuilder->createNamedParameter($type->value)),
                $queryBuilder->expr()->eq('status', $queryBuilder->createNamedParameter(ShippingLabelStatus::Created->value))
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative()
        ;

        return $row === false ? null : $this->mapRowsToShippingLabels([$row])[0];
    }

    /**
     * @param list<int> $shippingLabelUids
     *
     * @return array<int, list<ShippingLabelDocument>> by shipping label uid
     */
    private function findDocumentsByShippingLabelUids(array $shippingLabelUids): array
    {
        if ($shippingLabelUids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::DOCUMENT_TABLE_NAME);
        $rows = $queryBuilder
            ->select(...self::DOCUMENT_COLUMNS_WITHOUT_CONTENT)
            ->from(self::DOCUMENT_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in(
                    'shipping_label',
                    $queryBuilder->createNamedParameter($shippingLabelUids, Connection::PARAM_INT_ARRAY)
                )
            )
            ->orderBy('uid', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $documents = [];
        foreach ($rows as $row) {
            $document = self::mapRowToDocument($row);
            $documents[$document->shippingLabelUid][] = $document;
        }

        return $documents;
    }

    private function getCurrentTimestamp(): int
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return ($now instanceof DateTimeImmutable ? $now : new DateTimeImmutable())->getTimestamp();
    }

    private function findPidOfOrderItem(int $orderItemUid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::ORDER_ITEM_TABLE_NAME);
        $pid = $queryBuilder
            ->select('pid')
            ->from(self::ORDER_ITEM_TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($orderItemUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne()
        ;

        return is_int($pid) || is_string($pid) ? (int) $pid : 0;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<ShippingLabel>
     */
    private function mapRowsToShippingLabels(array $rows): array
    {
        $documents = $this->findDocumentsByShippingLabelUids(
            array_map(static fn (array $row): int => self::toInt($row['uid'] ?? 0), $rows)
        );

        return array_map(
            static fn (array $row): ShippingLabel => self::mapRowToShippingLabel($row, $documents[self::toInt($row['uid'] ?? 0)] ?? []),
            $rows
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param list<ShippingLabelDocument> $documents
     */
    private static function mapRowToShippingLabel(array $row, array $documents): ShippingLabel
    {
        $creationTimestamp = self::toInt($row['crdate'] ?? 0);

        return new ShippingLabel(
            orderItemUid: self::toInt($row['item'] ?? 0),
            type: ShippingLabelType::tryFrom(self::toString($row['type'] ?? '')) ?? ShippingLabelType::Shipping,
            status: ShippingLabelStatus::tryFrom(self::toString($row['status'] ?? '')) ?? ShippingLabelStatus::Created,
            carrier: self::toString($row['carrier'] ?? ''),
            trackingNumber: self::toString($row['tracking_number'] ?? ''),
            shipmentUid: self::toNullableUid($row['shipment'] ?? 0),
            parcelOptionTitle: self::toString($row['parcel_option_title'] ?? ''),
            carrierReference: self::toString($row['carrier_reference'] ?? ''),
            creationDate: $creationTimestamp > 0 ? (new DateTimeImmutable())->setTimestamp($creationTimestamp) : null,
            reversalUid: self::toNullableUid($row['reversal'] ?? 0),
            documents: $documents,
            uid: self::toInt($row['uid'] ?? 0),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function mapRowToDocument(array $row): ShippingLabelDocument
    {
        return new ShippingLabelDocument(
            shippingLabelUid: self::toInt($row['shipping_label'] ?? 0),
            type: LabelDocumentType::tryFrom(self::toString($row['type'] ?? '')) ?? LabelDocumentType::Other,
            mediaType: self::toString($row['media_type'] ?? ''),
            title: self::toString($row['title'] ?? ''),
            uid: self::toInt($row['uid'] ?? 0),
        );
    }

    private static function toInt(mixed $value): int
    {
        return is_int($value) || is_string($value) ? (int) $value : 0;
    }

    private static function toNullableUid(mixed $value): ?int
    {
        $uid = self::toInt($value);

        return $uid > 0 ? $uid : null;
    }

    private static function toString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
