<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order\Form;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;

/**
 * @internal
 */
final readonly class ReversalForm
{
    /**
     * @param array<array-key, mixed> $countsByOrderProductUid
     * @param array<array-key, mixed> $restockByOrderProductUid
     * @param array<array-key, mixed> $conditionsByOrderProductUid
     */
    public function __construct(
        public string $type = '',
        public array $countsByOrderProductUid = [],
        public array $restockByOrderProductUid = [],
        public array $conditionsByOrderProductUid = [],
        public string $status = '',
        public string $returnNumber = '',
        public string $reason = '',
        public string $note = '',
        public string $overrideReason = '',
    ) {
    }

    public function getReversalType(): ?ReversalType
    {
        return ReversalType::tryFrom($this->type);
    }

    /**
     * A cancellation created in the backend takes effect immediately, it is
     * created as accepted.
     */
    public function createReversal(int $orderItemUid, ReversalType $reversalType): Reversal
    {
        return new Reversal(
            orderItemUid: $orderItemUid,
            type: $reversalType,
            status: $reversalType === ReversalType::Cancellation ? CancellationStatus::ACCEPTED : $this->status,
            products: $this->createReversalProducts($reversalType),
            reason: trim($this->reason),
            returnNumber: trim($this->returnNumber),
            overrideReason: trim($this->overrideReason),
            note: trim($this->note),
        );
    }

    /**
     * @return list<ReversalProduct>
     */
    private function createReversalProducts(ReversalType $reversalType): array
    {
        $reversalProducts = [];
        foreach ($this->countsByOrderProductUid as $orderProductUid => $count) {
            if (!is_numeric($orderProductUid) || !is_numeric($count) || (int) $count <= 0) {
                continue;
            }
            $condition = $this->conditionsByOrderProductUid[$orderProductUid] ?? '';
            $reversalProducts[] = new ReversalProduct(
                orderProductUid: (int) $orderProductUid,
                count: (int) $count,
                isRestocked: (bool) ($this->restockByOrderProductUid[$orderProductUid] ?? false),
                condition: $reversalType === ReversalType::Return && is_string($condition)
                    ? ItemCondition::tryFrom($condition)
                    : null,
            );
        }

        return $reversalProducts;
    }
}
