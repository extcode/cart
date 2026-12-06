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
 * An editor refunds the returned book of the order O-1009 with goodwill and
 * then the rest of the order, see Tests/Acceptance/Fixtures/RefundsDatabase.php
 * for the order.
 */
class RefundCest
{
    private const PAYMENT_STATUS_SELECT = 'form[name="paymentStatus"] select';

    private const REFUNDS_TABLE = 'table.refunds';

    public function _before(Tester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnUrl('http://127.0.0.1:8080/typo3/module/cart/orders?id=105');
        $I->switchToIFrame('#typo3-contentIframe');
        $I->waitForText('O-1009', 10, 'table.table tbody');
        $I->click('O-1009');
        $I->waitForText('Order view for #O-1009', 10, 'h1');
    }

    public function theReturnAndThenTheRestOfTheOrderAreRefunded(Tester $I): void
    {
        $I->see('There are no refunds yet.', '.cart-order');
        $I->click('New refund', '.cart-order');

        $I->waitForText('New refund for order O-1009', 10, 'h1');
        $I->seeInField('#refund-count-91', '1');
        $I->seeInField('#refund-line-amount-0', '21.40');
        $I->dontSeeElement('#refund-line-amount-2');
        $I->fillField('#refund-free-line-title', 'Goodwill');
        $I->selectOption('#refund-free-line-tax-class', 'normal');
        $I->fillField('#refund-free-line-amount', '2.00');
        $I->selectOption('#refund-status', 'refunded');
        $I->click('Create refund');

        $I->waitForText('The refund was successfully created.', 10, '.cart-order');
        $I->see('1 × Book', self::REFUNDS_TABLE);
        $I->see('Goodwill', self::REFUNDS_TABLE);
        Assert::assertSame('partially_refunded', $I->grabValueFrom(self::PAYMENT_STATUS_SELECT));

        $I->click('Generate credit note', self::REFUNDS_TABLE);
        $I->waitForText('The credit note number is 1, but no PDF was generated.', 10, '.cart-order');

        $I->click('New refund', '.cart-order');
        $I->waitForText('New refund for order O-1009', 10, 'h1');
        $I->seeInField('#refund-count-91', '0');
        $I->dontSeeElement('#refund-line-amount-0');
        $I->fillField('#refund-free-line-title', 'Rest of the order');
        $I->selectOption('#refund-free-line-tax-class', 'normal');
        $I->fillField('#refund-free-line-amount', '24.40');
        $I->selectOption('#refund-status', 'refunded');
        $I->click('Create refund');

        $I->waitForText('The refund was successfully created.', 10, '.cart-order');
        Assert::assertSame('refunded', $I->grabValueFrom(self::PAYMENT_STATUS_SELECT));
        $I->seeNumberOfElements(self::REFUNDS_TABLE . ' tbody tr', 2);

        $I->click('New refund', '.cart-order');
        $I->waitForText('New refund for order O-1009', 10, 'h1');
        $I->click('Close', '.t3js-module-docheader-buttons');
        $I->waitForText('Order view for #O-1009', 10, 'h1');
    }
}
