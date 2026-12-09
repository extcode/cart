<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Controller\Backend\Order\Form\ReturnLabelForm;
use Extcode\Cart\Controller\Backend\Order\Form\ShippingLabelForm;
use Extcode\Cart\Domain\Log\LogServiceInterface;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabel;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelRepository;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelResult;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelService;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

/**
 * @internal
 */
final class ShippingLabelController extends AbstractFulfillmentController
{
    private const LABEL_PREFIX = 'tx_cart.controller.order.action.shipping_label.';

    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        Features $features,
        OrderChangeContextFactory $orderChangeContextFactory,
        private readonly ShippingLabelService $shippingLabelService,
        private readonly ShippingLabelRepository $shippingLabelRepository,
    ) {
        parent::__construct($statusChangeService, $logService, $features, $orderChangeContextFactory);
    }

    public function createAction(
        #[IgnoreValidation]
        Item $orderItem,
        ShippingLabelForm $shippingLabelForm
    ): ResponseInterface {
        if ($this->isFulfillmentEnabled()) {
            $this->report(
                $this->shippingLabelService->createShippingLabel(
                    $orderItem,
                    $shippingLabelForm->shipment,
                    $shippingLabelForm->parcelOption,
                    $shippingLabelForm->withReturnLabel,
                    $this->createOrderChangeContext()
                )
            );
        }

        return $this->redirectToOrder($orderItem);
    }

    public function createReturnAction(
        #[IgnoreValidation]
        Item $orderItem,
        ReturnLabelForm $returnLabelForm
    ): ResponseInterface {
        if ($this->isFulfillmentEnabled()) {
            $this->report(
                $this->shippingLabelService->createReturnLabel(
                    $orderItem,
                    $returnLabelForm->carrier,
                    $returnLabelForm->getShippingLabelUid(),
                    $returnLabelForm->getReversalUid(),
                    $this->createOrderChangeContext()
                )
            );
        }

        return $this->redirectToOrder($orderItem);
    }

    public function cancelAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $shippingLabel = 0
    ): ResponseInterface {
        if ($this->isFulfillmentEnabled()) {
            $this->report(
                $this->shippingLabelService->cancel($orderItem, $shippingLabel, $this->createOrderChangeContext())
            );
        }

        return $this->redirectToOrder($orderItem);
    }

    public function downloadAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $document = 0
    ): ResponseInterface {
        $labelDocument = $this->shippingLabelRepository->findDocument($document);
        $shippingLabel = $labelDocument === null ? null : $this->shippingLabelRepository->findByUid($labelDocument->shippingLabelUid);
        $content = $this->shippingLabelRepository->findDocumentContent($document);
        if ($labelDocument === null || $shippingLabel === null || $shippingLabel->orderItemUid !== $orderItem->getUid() || $content === null) {
            $this->report(new ShippingLabelResult(ShippingLabelOutcome::NotFound));

            return $this->redirectToOrder($orderItem);
        }

        $fileName = implode('-', [
            $shippingLabel->carrier,
            $shippingLabel->type->value,
            str_replace('_', '-', $labelDocument->type->value),
            preg_replace('/[^A-Za-z0-9]/', '', $shippingLabel->trackingNumber),
        ]) . '.' . $labelDocument->getFileExtension();
        $body = $this->streamFactory->createStream($content);

        return $this->responseFactory->createResponse()
            ->withHeader('Content-Type', $labelDocument->mediaType)
            ->withHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->withHeader('Content-Length', (string) $body->getSize())
            ->withHeader('Cache-Control', 'private, no-store')
            ->withBody($body)
        ;
    }

    private function report(ShippingLabelResult $result): void
    {
        $key = match ($result->outcome) {
            ShippingLabelOutcome::Created => 'created',
            ShippingLabelOutcome::CanceledAtCarrier => 'canceled',
            ShippingLabelOutcome::VoidedInShop => 'voided',
            ShippingLabelOutcome::NotFound => 'not_found',
            ShippingLabelOutcome::ShipmentCanceled => 'shipment_canceled',
            ShippingLabelOutcome::AlreadyLabeled => 'already_labeled',
            ShippingLabelOutcome::ReturnAlreadyLabeled => 'return_already_labeled',
            ShippingLabelOutcome::ReturnCompleted => 'return_completed',
            ShippingLabelOutcome::MissingAddress => 'missing_address',
            ShippingLabelOutcome::UnknownCountry => 'unknown_country',
            ShippingLabelOutcome::NotConfigured => 'not_configured',
            ShippingLabelOutcome::CarrierError => 'carrier_error',
        };
        $severity = match ($result->outcome) {
            ShippingLabelOutcome::Created, ShippingLabelOutcome::CanceledAtCarrier => ContextualFeedbackSeverity::OK,
            ShippingLabelOutcome::VoidedInShop => ContextualFeedbackSeverity::WARNING,
            default => ContextualFeedbackSeverity::ERROR,
        };
        $trackingNumbers = implode(', ', array_map(
            static fn (ShippingLabel $shippingLabel): string => $shippingLabel->trackingNumber,
            $result->shippingLabels
        ));

        $this->addFlashMessage(
            self::translate(self::LABEL_PREFIX . $key, [$trackingNumbers, $result->carrierErrorMessage]),
            '',
            $severity
        );

        if ($result->returnLabelErrorMessage !== '') {
            $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'return_label_error', [$result->returnLabelErrorMessage]),
                '',
                ContextualFeedbackSeverity::WARNING
            );
        }
    }
}
