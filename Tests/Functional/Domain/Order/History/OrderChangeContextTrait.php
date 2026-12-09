<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\History;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\History\OrderChangeContext;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;

trait OrderChangeContextTrait
{
    private function createOrderChangeContext(OrderChangeSource $source, string $initiator = ''): OrderChangeContext
    {
        $orderChangeContextFactory = $this->get(OrderChangeContextFactory::class);
        self::assertInstanceOf(OrderChangeContextFactory::class, $orderChangeContextFactory);

        return $orderChangeContextFactory->withSource($source, $initiator);
    }
}
