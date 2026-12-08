<?php

declare(strict_types=1);

namespace Extcode\Cart\Event\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\Reversal\RestockProduct;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal;

/**
 * Dispatched once when a cancellation or a return becomes accepted, outside of
 * the database transaction. The product extensions put the products of their
 * product type back into stock. The cancellation or return stays accepted if
 * a listener reports an error, the editor has to correct the stock by hand.
 *
 * @internal
 */
final class RestockOrderProductsEvent
{
    /**
     * @var list<string>
     */
    private array $errors = [];

    /**
     * @param list<RestockProduct> $restockProducts
     */
    public function __construct(
        private readonly Reversal $reversal,
        private readonly array $restockProducts,
    ) {
    }

    public function addError(string $message): void
    {
        $this->errors[] = $message;
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getReversal(): Reversal
    {
        return $this->reversal;
    }

    /**
     * @return list<RestockProduct>
     */
    public function getRestockProducts(): array
    {
        return $this->restockProducts;
    }
}
