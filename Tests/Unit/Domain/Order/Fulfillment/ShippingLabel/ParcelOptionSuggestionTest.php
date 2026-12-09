<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Unit\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierProduct;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\CarrierRegistry;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ParcelOption;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ParcelOptionSuggestion;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\SuggestedParcelOption;
use Extcode\Cart\Tests\Fixtures\ShippingLabel\FakeCarrier;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Country\Country;
use TYPO3\CMS\Core\Country\CountryProvider;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ParcelOptionSuggestion::class)]
#[CoversClass(SuggestedParcelOption::class)]
#[CoversClass(CarrierProduct::class)]
#[CoversClass(CarrierRegistry::class)]
final class ParcelOptionSuggestionTest extends UnitTestCase
{
    private ParcelOptionSuggestion $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new ParcelOptionSuggestion(new CarrierRegistry([new FakeCarrier()]));
    }

    #[Test]
    public function recommendsTheCheapestOptionWhichCoversTheValueWithTracking(): void
    {
        $suggestions = $this->subject->suggest(
            [
                self::createParcelOption(1, price: 5.49, hasTracking: true, coverage: 500.0),
                self::createParcelOption(2, price: 3.99, hasTracking: true, coverage: 0.0),
                self::createParcelOption(3, price: 2.50, hasTracking: false, coverage: 0.0),
                self::createParcelOption(4, price: 4.99, hasTracking: true, coverage: 500.0),
            ],
            self::getCountry('DE'),
            120.0
        );

        self::assertSame([4, 1, 3, 2], self::getUids($suggestions));
        self::assertTrue($suggestions[0]->isRecommended);
        self::assertFalse($suggestions[1]->isRecommended);
        self::assertFalse($suggestions[2]->coversValue);
        self::assertFalse($suggestions[2]->meetsTrackingRequirement);
    }

    #[Test]
    public function allowsOptionsWithoutTrackingBelowTheTrackingValue(): void
    {
        $suggestions = $this->subject->suggest(
            [
                self::createParcelOption(1, price: 5.49, hasTracking: true, coverage: 500.0),
                self::createParcelOption(2, price: 2.50, hasTracking: false, coverage: 50.0),
            ],
            self::getCountry('DE'),
            20.0,
            valueOfGoodsRequiringTracking: 30.0
        );

        self::assertSame([2, 1], self::getUids($suggestions));
        self::assertTrue($suggestions[0]->isRecommended);
    }

    #[Test]
    public function recommendsNothingIfNoOptionIsSuitable(): void
    {
        $suggestions = $this->subject->suggest(
            [
                self::createParcelOption(1, price: 5.49, hasTracking: true, coverage: 500.0),
            ],
            self::getCountry('DE'),
            800.0
        );

        self::assertSame([1], self::getUids($suggestions));
        self::assertFalse($suggestions[0]->isRecommended);
    }

    #[Test]
    public function skipsOptionsWhichCannotBeSentToTheCountry(): void
    {
        $suggestions = $this->subject->suggest(
            [
                self::createParcelOption(1, product: 'NATIONAL'),
                self::createParcelOption(2, product: 'INTERNATIONAL'),
                self::createParcelOption(3, carrier: 'uninstalled'),
                self::createParcelOption(4, product: 'UNKNOWN'),
            ],
            self::getCountry('AT'),
            0.0
        );

        self::assertSame([2], self::getUids($suggestions));
    }

    #[Test]
    public function aCarrierProductRejectsACountryNameInsteadOfAnAlpha2IsoCode(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'The country code "Germany" of the carrier product "NATIONAL" is no upper case ISO 3166-1 alpha-2 code.',
            1796920001
        ));

        new CarrierProduct('NATIONAL', 'National parcel', alpha2CountryCodes: ['Germany']);
    }

    private static function createParcelOption(
        int $uid,
        string $carrier = 'fake',
        string $product = 'NATIONAL',
        float $price = 0.0,
        bool $hasTracking = true,
        float $coverage = 0.0
    ): ParcelOption {
        return new ParcelOption(
            uid: $uid,
            title: 'Option ' . $uid,
            carrier: $carrier,
            product: $product,
            services: [],
            weightInGram: 1000,
            hasTracking: $hasTracking,
            coverageIncludingAdditionalInsurance: $coverage,
            contractPrice: $price,
        );
    }

    private static function getCountry(string $alpha2IsoCode): Country
    {
        $country = (new CountryProvider(new NoopEventDispatcher()))->getByAlpha2IsoCode($alpha2IsoCode);
        self::assertInstanceOf(Country::class, $country);

        return $country;
    }

    /**
     * @param list<SuggestedParcelOption> $suggestions
     *
     * @return list<int>
     */
    private static function getUids(array $suggestions): array
    {
        return array_map(static fn (SuggestedParcelOption $suggestion): int => $suggestion->parcelOption->uid, $suggestions);
    }
}
