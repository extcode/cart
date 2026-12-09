<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Log\LogServiceInterface;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNoteGenerationOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNoteGenerationService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNotePdfRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;

/**
 * @internal
 */
final class CreditNoteController extends AbstractFulfillmentController
{
    private const LABEL_PREFIX = 'tx_cart.controller.order.action.generate_credit_note_action.';

    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        Features $features,
        OrderChangeContextFactory $orderChangeContextFactory,
        private readonly RefundRepository $refundRepository,
        private readonly CreditNotePdfRepository $creditNotePdfRepository,
        private readonly CreditNoteGenerationService $creditNoteGenerationService,
    ) {
        parent::__construct($statusChangeService, $logService, $features, $orderChangeContextFactory);
    }

    public function createAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $refund = 0
    ): ResponseInterface {
        if (!$this->isFulfillmentEnabled()) {
            return $this->redirectToOrder($orderItem);
        }

        $storedRefund = $this->findRefundOfOrder($refund, $orderItem);
        if ($storedRefund === null) {
            return $this->redirectToOrder($orderItem);
        }

        $result = $this->creditNoteGenerationService->generate($storedRefund, $orderItem, $this->pluginSettings, $this->createOrderChangeContext());
        $creditNoteNumber = $result->refund->creditNoteNumber ?? '';

        match ($result->outcome) {
            CreditNoteGenerationOutcome::Generated => $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . ($result->isPdfGenerated ? 'success' : 'no_pdf'), [$creditNoteNumber]),
                '',
                $result->isPdfGenerated ? ContextualFeedbackSeverity::OK : ContextualFeedbackSeverity::WARNING
            ),
            CreditNoteGenerationOutcome::RefundFailed => $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'refund_failed'),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
            CreditNoteGenerationOutcome::NoInvoiceNumber => $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'no_invoice_number'),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
            CreditNoteGenerationOutcome::NoNumber => $this->addFlashMessage(
                self::translate(self::LABEL_PREFIX . 'no_number'),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
        };

        return $this->redirectToOrder($orderItem);
    }

    public function downloadAction(
        #[IgnoreValidation]
        Item $orderItem,
        int $refund = 0
    ): ResponseInterface {
        $storedRefund = $this->findRefundOfOrder($refund, $orderItem);
        $creditNotePdfs = $storedRefund === null ? [] : $this->creditNotePdfRepository->findByRefund($storedRefund);
        $creditNotePdf = end($creditNotePdfs);
        if ($creditNotePdf === false) {
            if ($storedRefund !== null) {
                $this->addFlashMessage(
                    self::translate(self::LABEL_PREFIX . 'no_pdf_to_download'),
                    '',
                    ContextualFeedbackSeverity::ERROR
                );
            }

            return $this->redirectToOrder($orderItem);
        }

        return $this->responseFactory->createResponse()
            ->withHeader('Cache-Control', 'must-revalidate, post-check=0, pre-check=0')
            ->withHeader('Content-Description', 'File Transfer')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $creditNotePdf->getName() . '"')
            ->withHeader('Content-Length', (string) $creditNotePdf->getSize())
            ->withHeader('Content-Transfer-Encoding', 'binary')
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Expires', '0')
            ->withHeader('Pragma', 'public')
            ->withBody($this->streamFactory->createStream($creditNotePdf->getContents()))
        ;
    }

    private function findRefundOfOrder(int $refundUid, Item $orderItem): ?Refund
    {
        $refund = $this->refundRepository->findByUid($refundUid);
        if ($refund !== null && $refund->orderItemUid === $orderItem->getUid()) {
            return $refund;
        }

        $this->addFlashMessage(
            self::translate('tx_cart.controller.order.action.update_refund_action.not_found'),
            '',
            ContextualFeedbackSeverity::ERROR
        );

        return null;
    }
}
