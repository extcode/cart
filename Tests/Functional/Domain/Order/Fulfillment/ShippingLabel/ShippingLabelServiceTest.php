<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Model\Order\ShippingAddress;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentRepository;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CancelRequest;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelAddress;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocumentType;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelRequest;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\ReturnLabelRequest;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\CarrierRegistry;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ParcelOptionRepository;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabel;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelDocument;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelRepository;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelResult;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelService;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelType;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Tests\Fixtures\ShippingLabel\FakeCarrier;
use Extcode\Cart\Tests\ObjectAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Country\CountryProvider;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ShippingLabelService::class)]
#[CoversClass(ShippingLabelRepository::class)]
#[CoversClass(ShippingLabelResult::class)]
#[CoversClass(ShippingLabel::class)]
#[CoversClass(ShippingLabelDocument::class)]
#[CoversClass(ParcelOptionRepository::class)]
#[CoversClass(LabelAddress::class)]
final class ShippingLabelServiceTest extends FunctionalTestCase
{
    use TestingFramework;

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private FakeCarrier $carrier;

    private ShippingLabelService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderWithProducts.php');
        $this->importPHPDataSet(__DIR__ . '/Fixtures/ShipmentsAndParcelOptions.php');

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable('2026-12-06 10:30:00'))
        );

        $siteFinder = self::createStub(SiteFinder::class);
        $siteFinder->method('getSiteByPageId')->willReturn(new Site('shop', 1, []));

        $this->carrier = new FakeCarrier();
        $this->subject = new ShippingLabelService(
            new CarrierRegistry([$this->carrier]),
            $this->getService(ParcelOptionRepository::class),
            $this->getService(ShippingLabelRepository::class),
            $this->getService(ShipmentRepository::class),
            $this->getService(ReversalRepository::class),
            $this->getService(OrderChangeRepository::class),
            $this->getService(OrderChangeContextFactory::class),
            $siteFinder,
            $this->getService(CountryProvider::class),
        );
    }

    #[Test]
    public function createShippingLabelStoresTheLabelsAndTheTrackingNumberOfTheShipment(): void
    {
        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1, withReturnLabel: true);

        self::assertSame(ShippingLabelOutcome::Created, $result->outcome);
        self::assertCount(2, $result->shippingLabels);
        [$shippingLabel, $returnLabel] = $result->shippingLabels;
        self::assertSame(ShippingLabelType::Shipping, $shippingLabel->type);
        self::assertSame('FAKE-1', $shippingLabel->trackingNumber);
        self::assertSame('reference', $shippingLabel->carrierReference);
        self::assertSame('Parcel up to 5 kg', $shippingLabel->parcelOptionTitle);
        self::assertSame(ShippingLabelType::Return, $returnLabel->type);
        self::assertSame(1, $returnLabel->shipmentUid);
        self::assertSame('%PDF shipping label', $this->getService(ShippingLabelRepository::class)->findDocumentContent($shippingLabel->documents[0]->uid));

        $request = $this->carrier->requests[0];
        self::assertInstanceOf(LabelRequest::class, $request);
        self::assertSame('O-1', $request->orderNumber);
        self::assertSame(['signature'], $request->parcelOption->services);
        self::assertSame('DEU', $request->receiver->country->getAlpha3IsoCode());
        self::assertSame('Erika Mustermann', $request->receiver->getName());
        self::assertSame('12a', $request->receiver->streetNumber);

        $shipment = $this->getService(ShipmentRepository::class)->findByUid(1);
        self::assertSame('Fake Parcel', $shipment?->carrier);
        self::assertSame('FAKE-1', $shipment->trackingNumber);
        self::assertSame('https://tracking.example.com/', $shipment->trackingUrl);

        $orderChanges = $this->getService(OrderChangeRepository::class)->findByOrderItem(1);
        self::assertCount(2, $orderChanges);
        self::assertSame(OrderChangeType::SHIPPING_LABEL, $orderChanges[0]->type);
        self::assertSame('created', $orderChanges[0]->newValue);
        self::assertSame('shipment:1', $orderChanges[0]->subject);
    }

    #[Test]
    public function createShippingLabelKeepsTheShippingLabelIfOnlyTheReturnLabelFailed(): void
    {
        $this->carrier->returnLabelErrorMessage = 'The return service is not booked.';

        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1, withReturnLabel: true);

        self::assertSame(ShippingLabelOutcome::Created, $result->outcome);
        self::assertSame('The return service is not booked.', $result->returnLabelErrorMessage);
        self::assertCount(1, $result->shippingLabels);
        self::assertSame('FAKE-1', $this->getService(ShipmentRepository::class)->findByUid(1)?->trackingNumber);
    }

    #[Test]
    public function createShippingLabelRejectsASecondLabelForTheShipment(): void
    {
        $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1);

        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1);

        self::assertSame(ShippingLabelOutcome::AlreadyLabeled, $result->outcome);
        self::assertCount(1, $this->carrier->requests);
    }

    #[Test]
    public function createShippingLabelRejectsACanceledShipment(): void
    {
        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 2, 1);

        self::assertSame(ShippingLabelOutcome::ShipmentCanceled, $result->outcome);
        self::assertSame([], $this->carrier->requests);
    }

    #[Test]
    public function createShippingLabelRejectsTheShipmentOfAnotherOrder(): void
    {
        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 3, 1);

        self::assertSame(ShippingLabelOutcome::NotFound, $result->outcome);
    }

    #[Test]
    public function createShippingLabelRejectsAParcelOptionOfAnUninstalledCarrier(): void
    {
        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 2);

        self::assertSame(ShippingLabelOutcome::NotFound, $result->outcome);
    }

    #[Test]
    public function createShippingLabelRejectsAnAddressWithACountryNameInsteadOfAnIsoCode(): void
    {
        $result = $this->subject->createShippingLabel(self::createOrderItem(1, 'Deutschland'), 1, 1);

        self::assertSame(ShippingLabelOutcome::UnknownCountry, $result->outcome);
        self::assertSame([], $this->carrier->requests);
    }

    #[Test]
    public function createShippingLabelRequiresTheCarrierToBeConfigured(): void
    {
        $this->carrier->isConfigured = false;

        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1);

        self::assertSame(ShippingLabelOutcome::NotConfigured, $result->outcome);
        self::assertSame([], $this->carrier->requests);
    }

    #[Test]
    public function createShippingLabelReportsTheErrorOfTheCarrierAndStoresNothing(): void
    {
        $this->carrier->errorMessage = 'The postal code is invalid.';

        $result = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1);

        self::assertSame(ShippingLabelOutcome::CarrierError, $result->outcome);
        self::assertSame('The postal code is invalid.', $result->carrierErrorMessage);
        self::assertSame([], $this->getService(ShippingLabelRepository::class)->findByOrderItem(1));
        self::assertSame('', $this->getService(ShipmentRepository::class)->findByUid(1)?->trackingNumber);
    }

    #[Test]
    public function createReturnLabelPassesTheTrackingNumberOfTheShippingLabel(): void
    {
        $shippingLabel = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1)->shippingLabels[0];

        $result = $this->subject->createReturnLabel(self::createOrderItem(1), '', $shippingLabel->uid);

        self::assertSame(ShippingLabelOutcome::Created, $result->outcome);
        self::assertSame(ShippingLabelType::Return, $result->shippingLabels[0]->type);
        self::assertSame(1, $result->shippingLabels[0]->shipmentUid);
        $request = $this->carrier->requests[1];
        self::assertInstanceOf(ReturnLabelRequest::class, $request);
        self::assertSame('FAKE-1', $request->trackingNumberOfShippingLabel);
        self::assertSame('reference', $request->carrierReferenceOfShippingLabel);
        self::assertSame('Erika Mustermann', $request->sender->getName());
    }

    #[Test]
    public function createReturnLabelWithoutShippingLabelUsesTheGivenCarrier(): void
    {
        $result = $this->subject->createReturnLabel(self::createOrderItem(1), 'fake');

        self::assertSame(ShippingLabelOutcome::Created, $result->outcome);
        self::assertNull($result->shippingLabels[0]->shipmentUid);
    }

    #[Test]
    public function createReturnLabelStoresAllDocumentsOfTheCarrierWithTheirType(): void
    {
        $shippingLabel = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1)->shippingLabels[0];
        $returnLabel = $this->subject->createReturnLabel(self::createOrderItem(1), 'fake')->shippingLabels[0];

        self::assertSame([LabelDocumentType::Label], array_map(static fn (ShippingLabelDocument $document): LabelDocumentType => $document->type, $shippingLabel->documents));
        [$labelDocument, $qrCodeDocument] = $returnLabel->documents;
        self::assertSame(LabelDocumentType::Label, $labelDocument->type);
        self::assertSame('application/pdf', $labelDocument->mediaType);
        self::assertSame(LabelDocumentType::QrCode, $qrCodeDocument->type);
        self::assertSame('image/png', $qrCodeDocument->mediaType);
        self::assertSame($returnLabel->uid, $qrCodeDocument->shippingLabelUid);

        $shippingLabelRepository = $this->getService(ShippingLabelRepository::class);
        self::assertSame('%PDF return label', $shippingLabelRepository->findDocumentContent($labelDocument->uid));
        self::assertSame(FakeCarrier::QR_CODE_WITH_MULTIBYTE_SEQUENCES, $shippingLabelRepository->findDocumentContent($qrCodeDocument->uid));
        self::assertEquals($qrCodeDocument, $shippingLabelRepository->findDocument($qrCodeDocument->uid));
    }

    #[Test]
    public function createReturnLabelForAReturnTakesTheShippingLabelOfTheReturnedProducts(): void
    {
        $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1);

        $result = $this->subject->createReturnLabel(self::createOrderItem(1), '', reversalUid: 1);

        self::assertSame(ShippingLabelOutcome::Created, $result->outcome);
        $returnLabel = $result->shippingLabels[0];
        self::assertSame(1, $returnLabel->reversalUid);
        self::assertSame(1, $returnLabel->shipmentUid);
        self::assertSame($returnLabel->uid, $this->getService(ShippingLabelRepository::class)->findActiveReturnLabelOfReversal(1)?->uid);
        $request = $this->carrier->requests[1];
        self::assertInstanceOf(ReturnLabelRequest::class, $request);
        self::assertSame('FAKE-1', $request->trackingNumberOfShippingLabel);
        $orderChanges = $this->getService(OrderChangeRepository::class)->findByOrderItem(1);
        self::assertSame('reversal:1', $orderChanges[0]->subject);
    }

    #[Test]
    public function createReturnLabelForProductsOfSeveralShipmentsUsesTheGivenCarrier(): void
    {
        $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1);
        $this->subject->createShippingLabel(self::createOrderItem(1), 4, 1);

        $result = $this->subject->createReturnLabel(self::createOrderItem(1), 'fake', reversalUid: 5);

        self::assertSame(ShippingLabelOutcome::Created, $result->outcome);
        self::assertSame(5, $result->shippingLabels[0]->reversalUid);
        self::assertNull($result->shippingLabels[0]->shipmentUid);
    }

    #[Test]
    public function createReturnLabelRejectsASecondReturnLabelForTheReturn(): void
    {
        $returnLabel = $this->subject->createReturnLabel(self::createOrderItem(1), 'fake', reversalUid: 1)->shippingLabels[0];

        self::assertSame(
            ShippingLabelOutcome::ReturnAlreadyLabeled,
            $this->subject->createReturnLabel(self::createOrderItem(1), 'fake', reversalUid: 1)->outcome
        );

        $this->subject->cancel(self::createOrderItem(1), $returnLabel->uid);
        self::assertSame(
            ShippingLabelOutcome::Created,
            $this->subject->createReturnLabel(self::createOrderItem(1), 'fake', reversalUid: 1)->outcome
        );
    }

    #[Test]
    public function createReturnLabelRejectsACompletedReturn(): void
    {
        $result = $this->subject->createReturnLabel(self::createOrderItem(1), 'fake', reversalUid: 2);

        self::assertSame(ShippingLabelOutcome::ReturnCompleted, $result->outcome);
        self::assertSame([], $this->carrier->requests);
    }

    #[Test]
    public function createReturnLabelRejectsACancellationAndTheReturnOfAnotherOrder(): void
    {
        self::assertSame(ShippingLabelOutcome::NotFound, $this->subject->createReturnLabel(self::createOrderItem(1), 'fake', reversalUid: 3)->outcome);
        self::assertSame(ShippingLabelOutcome::NotFound, $this->subject->createReturnLabel(self::createOrderItem(1), 'fake', reversalUid: 4)->outcome);
        self::assertSame([], $this->carrier->requests);
    }

    #[Test]
    public function cancelCancelsTheLabelAtTheCarrierAndClearsTheTrackingOfTheShipment(): void
    {
        $shippingLabel = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1)->shippingLabels[0];

        $result = $this->subject->cancel(self::createOrderItem(1), $shippingLabel->uid);

        self::assertSame(ShippingLabelOutcome::CanceledAtCarrier, $result->outcome);
        self::assertInstanceOf(CancelRequest::class, $this->carrier->requests[1]);
        self::assertSame(ShippingLabelStatus::CanceledAtCarrier, $this->getService(ShippingLabelRepository::class)->findByUid($shippingLabel->uid)?->status);
        $shipment = $this->getService(ShipmentRepository::class)->findByUid(1);
        self::assertSame('', $shipment?->trackingNumber);
        self::assertSame('', $shipment->carrier);

        $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1);
        self::assertCount(2, $this->getService(ShippingLabelRepository::class)->findByOrderItem(1));
    }

    #[Test]
    public function cancelVoidsALabelTheCarrierCannotCancel(): void
    {
        $returnLabel = $this->subject->createReturnLabel(self::createOrderItem(1), 'fake')->shippingLabels[0];

        $result = $this->subject->cancel(self::createOrderItem(1), $returnLabel->uid);

        self::assertSame(ShippingLabelOutcome::VoidedInShop, $result->outcome);
        self::assertCount(1, $this->carrier->requests);
        self::assertSame(ShippingLabelStatus::VoidedInShop, $this->getService(ShippingLabelRepository::class)->findByUid($returnLabel->uid)?->status);
    }

    #[Test]
    public function cancelReportsTheErrorOfTheCarrierAndKeepsTheLabel(): void
    {
        $shippingLabel = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1)->shippingLabels[0];
        $this->carrier->errorMessage = 'The shipment is manifested already.';

        $result = $this->subject->cancel(self::createOrderItem(1), $shippingLabel->uid);

        self::assertSame(ShippingLabelOutcome::CarrierError, $result->outcome);
        self::assertSame(ShippingLabelStatus::Created, $this->getService(ShippingLabelRepository::class)->findByUid($shippingLabel->uid)?->status);
        self::assertSame('FAKE-1', $this->getService(ShipmentRepository::class)->findByUid(1)?->trackingNumber);
    }

    #[Test]
    public function cancelRejectsTheLabelOfAnotherOrder(): void
    {
        $shippingLabel = $this->subject->createShippingLabel(self::createOrderItem(1), 1, 1)->shippingLabels[0];

        $result = $this->subject->cancel(self::createOrderItem(2), $shippingLabel->uid);

        self::assertSame(ShippingLabelOutcome::NotFound, $result->outcome);
        self::assertSame(ShippingLabelStatus::Created, $this->getService(ShippingLabelRepository::class)->findByUid($shippingLabel->uid)?->status);
    }

    private static function createOrderItem(int $uid, string $country = 'de'): Item
    {
        $shippingAddress = new ShippingAddress();
        $shippingAddress->setFirstName('Erika');
        $shippingAddress->setLastName('Mustermann');
        $shippingAddress->setStreet('Hauptstraße');
        $shippingAddress->setStreetNumber('12a');
        $shippingAddress->setZip('10115');
        $shippingAddress->setCity('Berlin');
        $shippingAddress->setCountry($country);

        $orderItem = new Item();
        ObjectAccess::setProperty($orderItem, 'uid', $uid);
        $orderItem->setPid(105);
        $orderItem->setOrderNumber('O-' . $uid);
        $orderItem->setShippingAddress($shippingAddress);

        return $orderItem;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $className
     *
     * @return T
     */
    private function getService(string $className): object
    {
        $service = $this->get($className);
        self::assertInstanceOf($className, $service);

        return $service;
    }
}
