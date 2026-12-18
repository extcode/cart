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
use Extcode\Cart\Domain\Model\Cart\ProductImage;
use Extcode\Cart\Domain\Model\Cart\TaxClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ProductImage::class)]
final class ProductImageTest extends UnitTestCase
{
    #[Test]
    public function fromAdditionalsReturnsNullWithoutProductImage(): void
    {
        self::assertNull(
            ProductImage::fromAdditionals(self::createProduct())
        );
    }

    #[Test]
    public function fromAdditionalsReturnsNullForOtherValuesStoredUnderTheKey(): void
    {
        $product = self::createProduct();
        $product->setAdditional(CartAdditionals::KEY, [ProductImage::ADDITIONAL_KEY => 5]);

        self::assertNull(
            ProductImage::fromAdditionals($product)
        );
    }

    #[Test]
    public function fromAdditionalsReturnsTheProductImageAddedToTheProduct(): void
    {
        $product = self::createProduct();
        $productImage = new ProductImage(7);

        $productImage->addTo($product);

        self::assertSame(
            $productImage,
            ProductImage::fromAdditionals($product)
        );
    }

    #[Test]
    public function productImageIsRestoredFromSerializedProduct(): void
    {
        $product = self::createProduct();
        (new ProductImage(7))->addTo($product);

        $product = unserialize(serialize($product));

        self::assertInstanceOf(Product::class, $product);
        self::assertEquals(
            new ProductImage(7),
            ProductImage::fromAdditionals($product)
        );
    }

    #[Test]
    public function productImageIsEncodedAsJson(): void
    {
        $product = self::createProduct();
        (new ProductImage(7))->addTo($product);

        self::assertSame(
            '{"tx_cart":{"image":{"fileReferenceUid":7}}}',
            json_encode($product->getAdditionals())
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
