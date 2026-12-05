<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Unit\Domain\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantities;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(OrderProductQuantities::class)]
#[CoversClass(OrderProductQuantity::class)]
final class OrderProductQuantitiesTest extends UnitTestCase
{
    #[Test]
    public function hasCountsAvailableForCancellationIsTrueIfAnyProductIsNeitherInAShipmentNorCanceled(): void
    {
        self::assertTrue((new OrderProductQuantities(
            new OrderProductQuantity(11, true, 2, countInUncanceledShipments: 2),
            new OrderProductQuantity(12, true, 2, countInUncanceledShipments: 1),
        ))->hasCountsAvailableForCancellation());
        self::assertFalse((new OrderProductQuantities(
            new OrderProductQuantity(11, true, 2, countInUncanceledShipments: 1, countInUnrejectedCancellations: 1),
        ))->hasCountsAvailableForCancellation());
    }

    #[Test]
    public function hasCountsAvailableForReturnIsTrueIfAnyShippedProductIsNotReturned(): void
    {
        self::assertTrue((new OrderProductQuantities(
            new OrderProductQuantity(11, true, 2, shippedCount: 2, countInUnrejectedReturns: 1),
        ))->hasCountsAvailableForReturn());
        self::assertFalse((new OrderProductQuantities(
            new OrderProductQuantity(11, true, 2, shippedCount: 1, countInUnrejectedReturns: 1),
            new OrderProductQuantity(12, true, 1),
        ))->hasCountsAvailableForReturn());
    }
}
