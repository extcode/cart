<?php

declare(strict_types=1);

namespace Extcode\Cart\EventListener\Order\Create;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Number\NumberCounter;
use Extcode\Cart\Domain\Repository\Order\ItemRepository as OrderItemRepository;
use Extcode\Cart\Event\Order\NumberGeneratorEvent;
use Extcode\Cart\Event\Order\NumberGeneratorEventInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;

/**
 * Generates the credit note number of a refund. The number is only set if
 * the refund has none yet, a generated or entered number stays.
 *
 * @internal
 */
class CreditNoteNumber extends Number
{
    /**
     * @param array<string, mixed> $options prefix, format, offset and suffix of the number
     */
    public function __construct(
        PersistenceManager $persistenceManager,
        OrderItemRepository $orderItemRepository,
        private readonly RefundRepository $refundRepository,
        private readonly Context $context,
        array $options = [],
        ?NumberCounter $numberCounter = null
    ) {
        parent::__construct($persistenceManager, $orderItemRepository, $options, $numberCounter);
    }

    public function __invoke(NumberGeneratorEventInterface $event): void
    {
        $onlyGenerateNumberOfType = $event->getOnlyGenerateNumberOfType();
        if (!empty($onlyGenerateNumberOfType) && !in_array(Refund::DOCUMENT_TYPE, $onlyGenerateNumberOfType, true)) {
            return;
        }

        $refund = $event instanceof NumberGeneratorEvent ? $event->getDocumentSubject() : null;
        if (!$refund instanceof Refund || $refund->creditNoteNumber !== '') {
            return;
        }

        $creditNoteNumber = $this->generateNumber($event);
        $creditNoteDate = $this->getNow();
        if ($this->refundRepository->setCreditNoteIfNumberIsEmpty($refund->uid, $creditNoteNumber, $creditNoteDate)) {
            $event->setDocumentSubject($refund->withCreditNote($creditNoteNumber, $creditNoteDate));

            return;
        }

        // another request set the number in the meantime
        $storedRefund = $this->refundRepository->findByUid($refund->uid);
        if ($storedRefund !== null) {
            $event->setDocumentSubject($storedRefund);
        }
    }

    protected function getRegistryName(NumberGeneratorEventInterface $event): string
    {
        return 'lastCreditNote_' . $event->getOrderItem()->getCartPid();
    }

    private function getNow(): DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return $now instanceof DateTimeImmutable ? $now : new DateTimeImmutable();
    }
}
