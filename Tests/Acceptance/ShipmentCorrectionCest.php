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
 * An editor corrects the shipment of the order O-1008 which was set to
 * shipped by mistake, see Tests/Acceptance/Fixtures/ShipmentCorrectionDatabase.php
 * for the order.
 */
class ShipmentCorrectionCest
{
    private const SHIPMENT_STATUS_SELECT = 'form[name="shipmentStatus-8"] select';

    private const MODAL = '.modal';

    public function _before(Tester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnUrl('http://127.0.0.1:8080/typo3/module/cart/orders?id=105');
        $I->switchToIFrame('#typo3-contentIframe');
        $I->waitForText('O-1008', 10, 'table.table tbody');
        $I->click('O-1008');
        $I->waitForText('Order view for #O-1008', 10, 'h1');
    }

    public function changingAShippedShipmentBackHasToBeConfirmedWithTheOrderNumber(Tester $I): void
    {
        $I->selectOption(self::SHIPMENT_STATUS_SELECT, 'open');
        $I->click('update status', 'form[name="shipmentStatus-8"]');

        $I->switchToIFrame();
        $I->waitForText('Change a shipped shipment back?', 10, self::MODAL);
        $I->see('Enter the order number O-1008 to confirm:', self::MODAL);
        $I->click('Cancel', self::MODAL);
        $I->waitForElementNotVisible(self::MODAL, 10);

        $I->switchToIFrame('#typo3-contentIframe');
        Assert::assertSame('shipped', $I->grabValueFrom(self::SHIPMENT_STATUS_SELECT));
        $I->selectOption(self::SHIPMENT_STATUS_SELECT, 'open');
        $I->click('update status', 'form[name="shipmentStatus-8"]');

        $I->switchToIFrame();
        $I->waitForText('Change a shipped shipment back?', 10, self::MODAL);
        $I->fillField('#shipment-correction-confirmation', 'O-1007');
        $I->click('Change back', self::MODAL);
        $I->waitForElement(self::MODAL . ' input.is-invalid', 5);
        $I->fillField('#shipment-correction-confirmation', 'O-1008');
        $I->click('Change back', self::MODAL);

        $I->switchToIFrame('#typo3-contentIframe');
        $I->waitForText('The shipment was successfully updated.', 10, '.cart-order');
        Assert::assertSame('open', $I->grabValueFrom(self::SHIPMENT_STATUS_SELECT));
        $I->see('Correction of a shipped shipment', 'table.order-history');
    }
}
