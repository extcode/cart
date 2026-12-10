<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Configuration\TCA;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use BackedEnum;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocumentType;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ShippingLabelTcaTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    /**
     * @param class-string<BackedEnum> $enum
     */
    #[DataProvider('selectFieldsOfEnums')]
    #[Test]
    public function theSelectFieldOffersEveryCaseOfTheEnumWithALabel(string $table, string $column, string $enum): void
    {
        self::assertIsArray($GLOBALS['TCA']);
        $items = ArrayUtility::getValueByPath($GLOBALS['TCA'], [$table, 'columns', $column, 'config', 'items']);
        self::assertIsArray($items);

        self::assertSame(
            array_map(static fn (BackedEnum $case): int|string => $case->value, $enum::cases()),
            array_column($items, 'value')
        );

        $languageServiceFactory = $this->get(LanguageServiceFactory::class);
        self::assertInstanceOf(LanguageServiceFactory::class, $languageServiceFactory);
        $languageService = $languageServiceFactory->create('default');
        foreach (array_column($items, 'label') as $label) {
            self::assertIsString($label);
            self::assertNotSame('', $languageService->sL($label), 'The label "' . $label . '" is missing.');
        }
    }

    /**
     * @return iterable<string, array{string, string, class-string<BackedEnum>}>
     */
    public static function selectFieldsOfEnums(): iterable
    {
        yield 'type of the label' => ['tx_cart_domain_model_order_shippinglabel', 'type', ShippingLabelType::class];
        yield 'status of the label' => ['tx_cart_domain_model_order_shippinglabel', 'status', ShippingLabelStatus::class];
        yield 'type of the document' => ['tx_cart_domain_model_order_shippinglabel_document', 'type', LabelDocumentType::class];
    }
}
