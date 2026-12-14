<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\ViewHelpers;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Extcode\Cart\ViewHelpers\FileReferenceViewHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(FileReferenceViewHelper::class)]
final class FileReferenceViewHelperTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        $this->testExtensionsToLoad = [
            'extcode/cart',
        ];

        parent::setUp();

        (new PhpDataSet())->import([
            'sys_file_storage' => [
                [
                    'uid' => 1,
                    'name' => 'fileadmin',
                    'driver' => 'Local',
                    'is_default' => 1,
                    'is_online' => 1,
                    'is_browsable' => 1,
                    'is_public' => 1,
                    'is_writable' => 1,
                    'configuration' => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="basePath"><value index="vDEF">fileadmin/</value></field><field index="pathType"><value index="vDEF">relative</value></field><field index="caseSensitive"><value index="vDEF">1</value></field></language></sheet></data></T3FlexForms>',
                ],
            ],
            'sys_file' => [
                [
                    'uid' => 1,
                    'storage' => 1,
                    'identifier' => '/product.jpg',
                    'name' => 'product.jpg',
                    'mime_type' => 'image/jpeg',
                    'extension' => 'jpg',
                ],
            ],
            'sys_file_reference' => [
                [
                    'uid' => 7,
                    'uid_local' => 1,
                    'tablenames' => 'tx_cartproducts_domain_model_product_product',
                    'fieldname' => 'images',
                ],
                [
                    'uid' => 8,
                    'uid_local' => 1,
                    'tablenames' => 'tx_cartproducts_domain_model_product_product',
                    'fieldname' => 'images',
                    'deleted' => 1,
                ],
            ],
        ]);
    }

    #[Test]
    public function rendersTheChildrenWithTheFileReference(): void
    {
        self::assertSame('7:product.jpg', self::renderFileReference(7));
    }

    #[Test]
    public function rendersNothingForADeletedFileReference(): void
    {
        self::assertSame('', self::renderFileReference(8));
    }

    #[Test]
    public function rendersNothingForAMissingFileReference(): void
    {
        self::assertSame('', self::renderFileReference(9));
    }

    private static function renderFileReference(int $uid): string
    {
        $view = GeneralUtility::makeInstance(ViewFactoryInterface::class)
            ->create(new ViewFactoryData(null, null, null, __DIR__ . '/Fixtures/FileReference.html'))
        ;
        $view->assign('uid', $uid);

        return mb_trim($view->render());
    }
}
