<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order\Form;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;

/**
 * @internal
 */
final readonly class ReversalProductsForm
{
    /**
     * @param array<array-key, mixed> $restockByReversalProductUid
     * @param array<array-key, mixed> $conditionsByReversalProductUid
     */
    public function __construct(
        public int $reversal = 0,
        public string $fromStatus = '',
        public array $restockByReversalProductUid = [],
        public array $conditionsByReversalProductUid = [],
    ) {
    }

    /**
     * @return list<ReversalProduct>
     */
    public function createReversalProducts(Reversal $storedReversal): array
    {
        $reversalProducts = [];
        foreach ($storedReversal->products as $storedReversalProduct) {
            $uid = $storedReversalProduct->uid;
            $condition = $this->conditionsByReversalProductUid[$uid] ?? '';
            $reversalProducts[] = new ReversalProduct(
                orderProductUid: $storedReversalProduct->orderProductUid,
                count: $storedReversalProduct->count,
                isRestocked: (bool) ($this->restockByReversalProductUid[$uid] ?? false),
                condition: $storedReversal->type === ReversalType::Return && is_string($condition)
                    ? ItemCondition::tryFrom($condition)
                    : null,
                uid: $uid,
            );
        }

        return $reversalProducts;
    }
}
