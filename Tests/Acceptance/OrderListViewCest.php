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

/**
 * An editor switches the order list to the compact view and back.
 */
class OrderListViewCest
{
    public function _before(Tester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnUrl('http://127.0.0.1:8080/typo3/module/cart/orders?id=105');
        $I->switchToIFrame('#typo3-contentIframe');
        $I->waitForText('O-1006', 10, 'table.table tbody');
    }

    public function theEditorSwitchesToTheCompactViewAndBack(Tester $I): void
    {
        $I->see('First name', 'table.table thead');

        $I->click('.module-docheader button.dropdown-toggle');
        $I->waitForElementVisible('a.dropdown-item[title="Compact view"]', 5);
        $I->click('a.dropdown-item[title="Compact view"]');

        $I->waitForElement('.cart-list-compact', 10);
        $I->dontSee('First name', 'table.table thead');
        $I->seeElement('.cart-list-compact .order-payment-status-badge');

        $I->amOnUrl('http://127.0.0.1:8080/typo3/module/cart/orders?id=105');
        $I->switchToIFrame('#typo3-contentIframe');
        $I->waitForElement('.cart-list-compact', 10);

        $I->click('.module-docheader button.dropdown-toggle');
        $I->waitForElementVisible('a.dropdown-item[title="Classic view"]', 5);
        $I->click('a.dropdown-item[title="Classic view"]');

        $I->waitForText('First name', 10, 'table.table thead');
        $I->dontSeeElement('.cart-list-compact');
    }
}
