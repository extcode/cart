<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Unit\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\Refund\PaymentStatusDerivation;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(PaymentStatusDerivation::class)]
final class PaymentStatusDerivationTest extends UnitTestCase
{
    #[DataProvider('derivationDataProvider')]
    #[Test]
    public function deriveReturnsTheStatusDerivedFromTheRefundedAmount(string $storedStatus, float $refundedGross, string $expectedStatus): void
    {
        self::assertSame($expectedStatus, PaymentStatusDerivation::derive($storedStatus, $refundedGross, 86.79));
    }

    /**
     * @return iterable<string, array{string, float, string}>
     */
    public static function derivationDataProvider(): iterable
    {
        yield 'paid without refunds' => [PaymentStatus::PAID, 0.0, PaymentStatus::PAID];
        yield 'paid with a refund' => [PaymentStatus::PAID, 10.0, PaymentStatus::PARTIALLY_REFUNDED];
        yield 'paid and refunded completely' => [PaymentStatus::PAID, 86.79, PaymentStatus::REFUNDED];
        yield 'a rounding difference counts as refunded completely' => [PaymentStatus::PARTIALLY_REFUNDED, 86.786, PaymentStatus::REFUNDED];
        yield 'partially refunded without refunds anymore' => [PaymentStatus::PARTIALLY_REFUNDED, 0.0, PaymentStatus::PAID];
        yield 'refunded with less refunded' => [PaymentStatus::REFUNDED, 10.0, PaymentStatus::PARTIALLY_REFUNDED];
        yield 'an order which was never paid keeps its status' => [PaymentStatus::OPEN, 10.0, PaymentStatus::OPEN];
        yield 'a canceled order keeps its status' => [PaymentStatus::CANCELED, 86.79, PaymentStatus::CANCELED];
        yield 'a status of another extension is kept' => ['chargeback', 86.79, 'chargeback'];
    }
}
