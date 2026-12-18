<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Unit\Domain\Model\Cart;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Cart\CartAdditionals;
use Extcode\Cart\Domain\Model\Cart\Product;
use Extcode\Cart\Domain\Model\Cart\TaxClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CartAdditionals::class)]
final class CartAdditionalsTest extends UnitTestCase
{
    #[Test]
    public function getReturnsNullWithoutCartAdditionals(): void
    {
        self::assertNull(
            CartAdditionals::get(self::createProduct(), 'detailPage')
        );
    }

    #[Test]
    public function getReturnsNullIfTheCartKeyIsNoArray(): void
    {
        $product = self::createProduct();
        $product->setAdditional('tx_cart', 'own value');

        self::assertNull(
            CartAdditionals::get($product, 'detailPage')
        );
    }

    #[Test]
    public function setStoresTheValueUnderTheCartKey(): void
    {
        $product = self::createProduct();

        CartAdditionals::set($product, 'detailPage', 5);

        self::assertSame(
            ['tx_cart' => ['detailPage' => 5]],
            $product->getAdditionals()
        );
    }

    #[Test]
    public function setKeepsOtherCartAdditionalsAndOtherAdditionals(): void
    {
        $product = self::createProduct();
        $product->setAdditional('image', 'own value');
        CartAdditionals::set($product, 'detailPage', 5);

        CartAdditionals::set($product, 'image', 7);

        self::assertSame(
            [
                'image' => 'own value',
                'tx_cart' => [
                    'detailPage' => 5,
                    'image' => 7,
                ],
            ],
            $product->getAdditionals()
        );
    }

    private static function createProduct(): Product
    {
        return new Product(
            'simple',
            1001,
            'first-dummy-product',
            'First Dummy Product',
            10.00,
            new TaxClass(1, '19 %', 0.19, 'normal'),
            1
        );
    }
}
