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
use Extcode\Cart\Domain\Model\Cart\ProductDetailPage;
use Extcode\Cart\Domain\Model\Cart\TaxClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ProductDetailPage::class)]
final class ProductDetailPageTest extends UnitTestCase
{
    #[Test]
    public function fromAdditionalsReturnsNullWithoutDetailPage(): void
    {
        self::assertNull(
            ProductDetailPage::fromAdditionals(self::createProduct())
        );
    }

    #[Test]
    public function fromAdditionalsReturnsNullForOtherValuesStoredUnderTheKey(): void
    {
        $product = self::createProduct();
        $product->setAdditional(CartAdditionals::KEY, [ProductDetailPage::ADDITIONAL_KEY => 5]);

        self::assertNull(
            ProductDetailPage::fromAdditionals($product)
        );
    }

    #[Test]
    public function fromAdditionalsReturnsTheDetailPageAddedToTheProduct(): void
    {
        $product = self::createProduct();
        $detailPage = new ProductDetailPage(5, ['tx_cartproducts_showproduct' => ['product' => 1001]]);

        $detailPage->addTo($product);

        self::assertSame(
            $detailPage,
            ProductDetailPage::fromAdditionals($product)
        );
    }

    #[Test]
    public function detailPageIsRestoredFromSerializedProduct(): void
    {
        $product = self::createProduct();
        (new ProductDetailPage(5, ['tx_cartproducts_showproduct' => ['product' => 1001]]))->addTo($product);

        $product = unserialize(serialize($product));

        self::assertInstanceOf(Product::class, $product);
        self::assertEquals(
            new ProductDetailPage(5, ['tx_cartproducts_showproduct' => ['product' => 1001]]),
            ProductDetailPage::fromAdditionals($product)
        );
    }

    #[Test]
    public function detailPageIsEncodedAsJson(): void
    {
        $product = self::createProduct();
        (new ProductDetailPage(5, ['tx_cartproducts_showproduct' => ['product' => 1001]]))->addTo($product);

        self::assertSame(
            '{"tx_cart":{"detailPage":{"pageUid":5,"arguments":{"tx_cartproducts_showproduct":{"product":1001}}}}}',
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
