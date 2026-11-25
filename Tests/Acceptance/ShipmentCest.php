<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Acceptance;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Tests\Acceptance\Support\Tester;
use PHPUnit\Framework\Assert;

/**
 * An editor ships the order O-1006 in two shipments, see
 * Tests/Acceptance/Fixtures/ShipmentsDatabase.php for the order.
 */
class ShipmentCest
{
    private const SHIPPING_STATUS_SELECT = 'form[name="shippingStatus"] select';

    public function _before(Tester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnUrl('http://127.0.0.1:8080/typo3/module/cart/orders?id=105');
        $I->switchToIFrame('#typo3-contentIframe');
        $I->waitForText('O-1006', 10, 'table.table tbody');
        $I->click('O-1006');
        $I->waitForText('Order view for #O-1006', 10, 'h1');
    }

    public function aPartialDeliveryAndTheDeliveryOfTheRestShipTheOrder(Tester $I): void
    {
        $I->see('There are no shipments yet.', '.cart-order');
        $I->fillField('#new-shipment-count-61', '1');
        $I->fillField('#new-shipment-count-62', '0');
        $I->dontSeeElement('#new-shipment-count-63');
        $I->selectOption('#new-shipment-status', 'shipped');
        $I->fillField('#new-shipment-carrier', 'DHL');
        $I->click('Create shipment');

        $I->waitForText('The shipment was successfully created.', 10, '.cart-order');
        $I->waitForText('1 × Book', 10, 'table.shipments');
        $I->see('DHL', 'table.shipments');
        Assert::assertSame('partially_shipped', $I->grabValueFrom(self::SHIPPING_STATUS_SELECT));
        $I->seeInField('#new-shipment-count-61', '1');
        $I->seeInField('#new-shipment-count-62', '1');

        $I->selectOption('#new-shipment-status', 'shipped');
        $I->click('Create shipment');

        $I->waitForText('1 × Mug', 10, 'table.shipments');
        Assert::assertSame('shipped', $I->grabValueFrom(self::SHIPPING_STATUS_SELECT));
        $I->seeNumberOfElements('table.shipments tbody tr', 2);
        $I->dontSeeElement('form[name="newShipment"]');
    }
}
