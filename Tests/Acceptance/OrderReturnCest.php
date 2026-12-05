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
 * An editor cancels the book of the order O-1007 which is not shipped yet and
 * accepts the return of the shipped one, see
 * Tests/Acceptance/Fixtures/OrderReturnsDatabase.php for the order.
 */
class OrderReturnCest
{
    private const ORDER_RETURNS_TABLE = 'table.order-returns';

    public function _before(Tester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnUrl('http://127.0.0.1:8080/typo3/module/cart/orders?id=105');
        $I->switchToIFrame('#typo3-contentIframe');
        $I->waitForText('O-1007', 10, 'table.table tbody');
        $I->click('O-1007');
        $I->waitForText('Order view for #O-1007', 10, 'h1');
    }

    public function aPartialCancellationAndAnAcceptedReturnOfAShippedProduct(Tester $I): void
    {
        $I->see('There are no cancellations or returns yet.', '.cart-order');
        $I->seeInField('#new-cancellation-count-71', '0');
        $I->seeCheckboxIsChecked('#new-cancellation-restock-71');
        $I->fillField('#new-cancellation-count-71', '1');
        $I->fillField('#new-cancellation-reason', 'Ordered twice');
        $I->click('Cancel products');

        $I->waitForText('The products were successfully canceled.', 10, '.cart-order');
        $I->waitForText('1 × Book (restock)', 10, self::ORDER_RETURNS_TABLE);
        $I->dontSeeElement('#new-cancellation-count-71');
        $I->seeElement('#new-cancellation-count-72');

        $I->fillField('#new-return-count-71', '1');
        $I->selectOption('#new-return-status', 'requested');
        $I->fillField('#new-return-number', 'R-1007');
        $I->click('Create return');

        $I->waitForText('The return was successfully created.', 10, '.cart-order');
        $I->waitForText('R-1007', 10, self::ORDER_RETURNS_TABLE);
        $I->selectOption(self::ORDER_RETURNS_TABLE . ' select[name*="conditionsByOrderReturnProductUid"]', 'used');
        $I->checkOption(self::ORDER_RETURNS_TABLE . ' input[type="checkbox"][name*="restockByOrderReturnProductUid"]');
        $I->click('Update products', self::ORDER_RETURNS_TABLE);

        $I->waitForText('The products were successfully updated.', 10, '.cart-order');
        $I->selectOption(self::ORDER_RETURNS_TABLE . ' form[name^="orderReturnStatus-"] select', 'accepted');
        $I->click('update status', self::ORDER_RETURNS_TABLE);

        $I->waitForText('The status of the cancellation or return was successfully updated.', 10, '.cart-order');
        $I->waitForText('1 × Book (used, restock)', 10, self::ORDER_RETURNS_TABLE);
        $I->dontSeeElement(self::ORDER_RETURNS_TABLE . ' form');
        $I->dontSeeElement('form[name="newReturn"]');
    }
}
