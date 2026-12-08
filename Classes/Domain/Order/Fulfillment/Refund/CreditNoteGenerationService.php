<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Cart\Cart;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Domain\Order\Status\StatusTransition;
use Extcode\Cart\Event\Document\GenerateDocumentEvent;
use Extcode\Cart\Event\Order\NumberGeneratorEvent;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Generates the credit note of a refund: its number with the
 * NumberGeneratorEvent, its PDF with the GenerateDocumentEvent. Generating it
 * again keeps the number and adds a new PDF.
 *
 * @internal
 */
final readonly class CreditNoteGenerationService
{
    public function __construct(
        private RefundRepository $refundRepository,
        private CreditNotePdfRepository $creditNotePdfRepository,
        private OrderChangeRepository $orderChangeRepository,
        private StatusTransition $statusTransition,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @param array<array-key, mixed> $settings the settings of the cart plugin for the NumberGeneratorEvent
     *
     * @throws InvalidArgumentException
     */
    public function generate(
        Refund $refund,
        Item $orderItem,
        array $settings = [],
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): CreditNoteGenerationResult {
        if ($refund->uid === 0 || $refund->orderItemUid !== $orderItem->getUid()) {
            throw new InvalidArgumentException('A credit note is generated for a stored refund of the given order.', 1796700002);
        }

        if ($refund->status === RefundStatus::FAILED) {
            return new CreditNoteGenerationResult(CreditNoteGenerationOutcome::RefundFailed, $refund);
        }

        if ($orderItem->getInvoiceNumber() === '') {
            return new CreditNoteGenerationResult(CreditNoteGenerationOutcome::NoInvoiceNumber, $refund);
        }

        $previousNumber = $refund->creditNoteNumber;
        $refund = $this->generateNumber($refund, $orderItem, $settings);
        if ($refund->creditNoteNumber === '') {
            return new CreditNoteGenerationResult(CreditNoteGenerationOutcome::NoNumber, $refund);
        }

        if ($refund->creditNoteDate === null) {
            $now = $this->statusTransition->getNow();
            $this->refundRepository->setCreditNoteDateIfEmpty($refund->uid, $now);
            $refund = $this->refundRepository->findByUid($refund->uid) ?? $refund->withCreditNote($refund->creditNoteNumber, $now);
        }

        $pdfCount = count($this->creditNotePdfRepository->findByRefund($refund));
        $this->eventDispatcher->dispatch(new GenerateDocumentEvent($orderItem, Refund::DOCUMENT_TYPE, $refund));
        $isPdfGenerated = count($this->creditNotePdfRepository->findByRefund($refund)) > $pdfCount;

        $orderChange = new OrderChange(
            orderItem: $refund->orderItemUid,
            type: OrderChangeType::CREDIT_NOTE,
            oldValue: $previousNumber,
            newValue: $refund->creditNoteNumber,
            date: $this->statusTransition->getNow(),
            source: $this->statusTransition->resolveSource($request, $source),
            backendUser: $this->statusTransition->getBackendUserUid(),
            initiator: $initiator,
            subject: $refund->getOrderChangeSubject(),
        );

        return new CreditNoteGenerationResult(
            CreditNoteGenerationOutcome::Generated,
            $refund,
            $previousNumber === '',
            $isPdfGenerated,
            $orderChange->withUid($this->orderChangeRepository->add($orderChange)),
        );
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    private function generateNumber(Refund $refund, Item $orderItem, array $settings): Refund
    {
        if ($refund->creditNoteNumber !== '') {
            return $refund;
        }

        $numberGeneratorEvent = new NumberGeneratorEvent(new Cart([]), $orderItem, $settings, $refund);
        $numberGeneratorEvent->setOnlyGenerateNumberOfType([Refund::DOCUMENT_TYPE]);
        $this->eventDispatcher->dispatch($numberGeneratorEvent);

        $documentSubject = $numberGeneratorEvent->getDocumentSubject();

        return $documentSubject instanceof Refund && $documentSubject->uid === $refund->uid ? $documentSubject : $refund;
    }
}
