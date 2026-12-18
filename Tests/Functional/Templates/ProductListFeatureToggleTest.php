<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Templates;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Cart\Product;
use Extcode\Cart\Domain\Model\Cart\ProductDetailPage;
use Extcode\Cart\Domain\Model\Cart\ProductImage;
use Extcode\Cart\Domain\Model\Cart\ProductListFeatureToggle;
use Extcode\Cart\Domain\Model\Cart\TaxClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ProductListFeatureToggleTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        $this->testExtensionsToLoad = [
            'extcode/cart',
        ];

        parent::setUp();
    }

    #[Test]
    public function titleIsNotLinkedWithoutFeatureToggle(): void
    {
        self::assertSame(
            'First Dummy Product',
            self::renderSection('productTitle', self::createProductWithDetailPageAndImage())
        );
    }

    #[Test]
    public function titleIsNotLinkedWithFeatureToggleButWithoutDetailPage(): void
    {
        self::enableFeature(ProductListFeatureToggle::LINK_TO_DETAIL_PAGE);

        self::assertSame(
            'First Dummy Product',
            self::renderSection('productTitle', self::createProduct())
        );
    }

    #[Test]
    public function imageIsNotRenderedWithoutFeatureToggle(): void
    {
        self::assertSame(
            '',
            self::renderSection('productImage', self::createProductWithDetailPageAndImage())
        );
    }

    private static function enableFeature(string $feature): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'];
        self::assertIsArray($configuration);
        $GLOBALS['TYPO3_CONF_VARS'] = ArrayUtility::setValueByPath($configuration, ['SYS', 'features', $feature], true);
    }

    private static function renderSection(string $section, Product $product): string
    {
        $extbaseRequestParameters = new ExtbaseRequestParameters();
        $extbaseRequestParameters->setControllerExtensionName('Cart');
        $request = new Request(
            (new ServerRequest('https://example.com/'))
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
                ->withAttribute('language', new SiteLanguage(0, 'en_US.UTF-8', new Uri('/'), []))
                ->withAttribute('extbase', $extbaseRequestParameters)
        );

        $view = GeneralUtility::makeInstance(ViewFactoryInterface::class)->create(
            new ViewFactoryData(
                partialRootPaths: ['EXT:cart/Resources/Private/Partials/'],
                templatePathAndFilename: __DIR__ . '/Fixtures/ProductListSection.html',
                request: $request,
            )
        );
        $view->assignMultiple([
            'section' => $section,
            'product' => $product,
        ]);

        return mb_trim($view->render());
    }

    private static function createProductWithDetailPageAndImage(): Product
    {
        $product = self::createProduct();
        (new ProductDetailPage(5, ['tx_cartproducts_showproduct' => ['product' => 1001]]))->addTo($product);
        (new ProductImage(7))->addTo($product);

        return $product;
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
