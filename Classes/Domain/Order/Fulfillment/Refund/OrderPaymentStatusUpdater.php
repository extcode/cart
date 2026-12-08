<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use Extcode\Cart\Domain\Repository\Order\ItemRepository;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Writes the payment status derived from the refunded refunds, like a change
 * of an editor: with order history, status events and status mails.
 *
 * @internal
 */
final readonly class OrderPaymentStatusUpdater
{
    public function __construct(
        private ItemRepository $itemRepository,
        private RefundRepository $refundRepository,
        private StatusChangeService $statusChangeService,
    ) {
    }

    public function changeToDerivedStatus(
        int $orderItemUid,
        string $initiator = '',
        ?ServerRequestInterface $request = null,
        ?OrderChangeSource $source = null
    ): ?StatusChangeResult {
        $orderItem = $this->itemRepository->findByUid($orderItemUid);
        $payment = $orderItem instanceof Item ? $orderItem->getPayment() : null;
        if (!$orderItem instanceof Item || $payment === null) {
            return null;
        }

        $refundedGross = $this->sumRefundedGross($orderItemUid);
        $storedStatus = $payment->getStatus();
        $derivedStatus = PaymentStatusDerivation::derive($storedStatus, $refundedGross, $orderItem->getTotalGross());
        if ($derivedStatus === $storedStatus) {
            return null;
        }

        $result = $this->statusChangeService->change($payment, $derivedStatus, $storedStatus, $initiator, $request, $source);
        if ($result->outcome !== StatusChangeOutcome::Stale || $result->storedStatus === null) {
            return $result;
        }

        // the loaded order is outdated, e.g. the status was changed in the same request before
        $derivedStatus = PaymentStatusDerivation::derive($result->storedStatus, $refundedGross, $orderItem->getTotalGross());
        if ($derivedStatus === $result->storedStatus) {
            return null;
        }

        return $this->statusChangeService->change($payment, $derivedStatus, $result->storedStatus, $initiator, $request, $source);
    }

    private function sumRefundedGross(int $orderItemUid): float
    {
        $refundedGross = 0.0;
        foreach ($this->refundRepository->findByOrderItem($orderItemUid) as $refund) {
            if ($refund->status === RefundStatus::REFUNDED) {
                $refundedGross += $refund->getGross();
            }
        }

        return round($refundedGross, 5);
    }
}
