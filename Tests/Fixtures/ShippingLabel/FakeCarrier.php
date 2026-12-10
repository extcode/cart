<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Fixtures\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CancelRequest;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierException;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierInterface;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierProduct;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierService;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CreatedLabel;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelContext;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocument;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocumentType;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelRequest;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\ReturnLabelRequest;

final class FakeCarrier implements CarrierInterface
{
    public const QR_CODE_WITH_MULTIBYTE_SEQUENCES = "\x89PNG QR code \xC3\xA4\xC3\xB6";

    public bool $isConfigured = true;

    public string $errorMessage = '';

    public bool $canCancelShippingLabels = true;

    public string $returnLabelErrorMessage = '';

    /**
     * @var list<CancelRequest|LabelRequest|ReturnLabelRequest>
     */
    public array $requests = [];

    private int $labelCount = 0;

    public function getIdentifier(): string
    {
        return 'fake';
    }

    public function getTitle(): string
    {
        return 'Fake Parcel';
    }

    public function getProducts(): array
    {
        return [
            new CarrierProduct('NATIONAL', 'National parcel', alpha2CountryCodes: ['DE']),
            new CarrierProduct('INTERNATIONAL', 'International parcel', excludedAlpha2CountryCodes: ['DE']),
        ];
    }

    public function getServices(): array
    {
        return [
            new CarrierService('signature', 'Signature'),
        ];
    }

    public function isConfigured(LabelContext $context): bool
    {
        return $this->isConfigured;
    }

    public function createLabel(LabelRequest $request): CreatedLabel
    {
        $this->requests[] = $request;
        $this->throwOnError();

        return new CreatedLabel(
            trackingNumber: $this->createTrackingNumber(),
            documents: [new LabelDocument(LabelDocumentType::Label, '%PDF shipping label')],
            trackingUrl: 'https://tracking.example.com/',
            carrierReference: 'reference',
            returnLabel: $request->withReturnLabel && $this->returnLabelErrorMessage === '' ? $this->createReturnLabelOfCarrier() : null,
            returnLabelErrorMessage: $request->withReturnLabel ? $this->returnLabelErrorMessage : '',
        );
    }

    public function createReturnLabel(ReturnLabelRequest $request): CreatedLabel
    {
        $this->requests[] = $request;
        $this->throwOnError();

        return $this->createReturnLabelOfCarrier();
    }

    public function canCancel(CancelRequest $request): bool
    {
        return $this->canCancelShippingLabels && !$request->isReturnLabel;
    }

    public function cancel(CancelRequest $request): void
    {
        $this->requests[] = $request;
        $this->throwOnError();
    }

    private function throwOnError(): void
    {
        if ($this->errorMessage !== '') {
            throw new CarrierException($this->errorMessage, 1796900100);
        }
    }

    private function createReturnLabelOfCarrier(): CreatedLabel
    {
        return new CreatedLabel(
            $this->createTrackingNumber(),
            [
                new LabelDocument(LabelDocumentType::Label, '%PDF return label'),
                new LabelDocument(LabelDocumentType::QrCode, self::QR_CODE_WITH_MULTIBYTE_SEQUENCES, 'image/png'),
            ]
        );
    }

    private function createTrackingNumber(): string
    {
        return 'FAKE-' . ++$this->labelCount;
    }
}
