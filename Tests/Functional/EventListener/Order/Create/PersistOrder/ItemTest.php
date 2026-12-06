<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\EventListener\Order\Create\PersistOrder;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\TestingFramework;
use Extcode\Cart\Domain\Model\Cart\Cart;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Event\Order\PersistOrderEvent;
use Extcode\Cart\EventListener\Order\Create\PersistOrder\Item as PersistOrderItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(PersistOrderItem::class)]
final class ItemTest extends FunctionalTestCase
{
    use TestingFramework;

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
    }

    #[Test]
    public function anOrderOfANetCartIsStoredAsNetCart(): void
    {
        $this->persistOrder(new Cart([], isNetCart: true));

        self::assertSame([['net_cart' => 1]], $this->fetchNetCart());
    }

    #[Test]
    public function anOrderOfAGrossCartIsNotStoredAsNetCart(): void
    {
        $this->persistOrder(new Cart([]));

        self::assertSame([['net_cart' => 0]], $this->fetchNetCart());
    }

    private function persistOrder(Cart $cart): void
    {
        $subject = $this->get(PersistOrderItem::class);
        self::assertInstanceOf(PersistOrderItem::class, $subject);
        $subject(new PersistOrderEvent(
            $cart,
            new Item(),
            ['settings' => ['order' => ['pid' => 105], 'format' => ['currency' => ['currencySign' => '€']]]]
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchNetCart(): array
    {
        return $this->getConnectionPool()->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)
            ->select(['net_cart'], self::ORDER_ITEM_TABLE_NAME)
            ->fetchAllAssociative()
        ;
    }
}
