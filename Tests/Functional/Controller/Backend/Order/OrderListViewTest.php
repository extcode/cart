<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\ViewHelpers\Order\StatusBadgeViewHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * The editor switches between the classic and the compact view of the order
 * list, the choice is stored in the module data of the backend user.
 */
#[CoversClass(StatusBadgeViewHelper::class)]
final class OrderListViewTest extends AbstractOrderStatusTestCase
{
    protected array $orderStatusExtensionsToLoad = [
        'typo3conf/ext/cart/Tests/Fixtures/cart_order_status',
        'typo3conf/ext/cart/Tests/Fixtures/cart_order_status_extended',
    ];

    #[Test]
    public function theClassicViewIsTheDefault(): void
    {
        $this->createOrder(1, PaymentStatus::OPEN, ShippingStatus::OPEN);

        $html = (string) self::dispatchListAction()->getBody();

        self::assertStringNotContainsString('cart-list-compact', $html);
        self::assertStringContainsString('<td class="order-payment-status-open">', $html, 'The classic view keeps its CSS classes.');
    }

    #[Test]
    public function theChosenViewIsStoredForTheEditor(): void
    {
        $this->createOrder(1, PaymentStatus::OPEN, ShippingStatus::OPEN);

        self::assertStringContainsString('cart-list-compact', (string) self::dispatchListActionWithListView('compact')->getBody());
        self::assertStringContainsString('cart-list-compact', (string) self::dispatchListAction()->getBody());

        self::assertStringNotContainsString('cart-list-compact', (string) self::dispatchListActionWithListView('classic')->getBody());
        self::assertStringNotContainsString('cart-list-compact', (string) self::dispatchListAction()->getBody());
    }

    #[Test]
    public function anUnknownViewIsReplacedByTheDefault(): void
    {
        $this->createOrder(1, PaymentStatus::OPEN, ShippingStatus::OPEN);
        self::dispatchListActionWithListView('compact');

        self::assertStringNotContainsString('cart-list-compact', (string) self::dispatchListActionWithListView('wide')->getBody());
        self::assertStringNotContainsString('cart-list-compact', (string) self::dispatchListAction()->getBody());
    }

    #[Test]
    public function theViewMenuOffersBothViews(): void
    {
        $html = (string) self::dispatchListAction()->getBody();

        self::assertStringContainsString('Classic view', $html);
        self::assertStringContainsString('Compact view', $html);
    }

    #[Test]
    public function theCompactViewLinksTheOrderNumberToTheOrderView(): void
    {
        $this->createOrder(1, PaymentStatus::OPEN, ShippingStatus::OPEN);

        $html = self::normalizeWhitespace((string) self::dispatchListActionWithListView('compact')->getBody());

        self::assertMatchesRegularExpression('/<a href="[^"]*orderItem[^"]*">O-001<\/a>/', $html);
    }

    #[DataProvider('statusBadgeDataProvider')]
    #[Test]
    public function theCompactViewShowsTheStatusAsBadge(string $paymentStatus, string $shippingStatus, string $expectedPaymentBadge, string $expectedShippingBadge): void
    {
        $this->createOrder(1, $paymentStatus, $shippingStatus);

        $html = (string) self::dispatchListActionWithListView('compact')->getBody();

        self::assertStringContainsString($expectedPaymentBadge, $html);
        self::assertStringContainsString($expectedShippingBadge, $html);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function statusBadgeDataProvider(): iterable
    {
        yield 'open' => [
            PaymentStatus::OPEN,
            ShippingStatus::OPEN,
            '<span class="badge badge-danger order-payment-status-badge">open</span>',
            '<span class="badge badge-danger order-shipping-status-badge">open</span>',
        ];
        yield 'in progress' => [
            PaymentStatus::PENDING,
            ShippingStatus::PARTIALLY_SHIPPED,
            '<span class="badge badge-warning order-payment-status-badge">Awaiting payment</span>',
            '<span class="badge badge-warning order-shipping-status-badge">partially shipped</span>',
        ];
        yield 'done' => [
            PaymentStatus::PAID,
            ShippingStatus::SHIPPED,
            '<span class="badge badge-success order-payment-status-badge">paid</span>',
            '<span class="badge badge-success order-shipping-status-badge">shipped</span>',
        ];
        yield 'canceled and not required' => [
            PaymentStatus::CANCELED,
            ShippingStatus::NOT_REQUIRED,
            '<span class="badge badge-default order-payment-status-badge">canceled</span>',
            '<span class="badge badge-default order-shipping-status-badge">not required</span>',
        ];
        yield 'status of other extensions and not registered status' => [
            'refunded',
            'not_registered',
            '<span class="badge badge-default order-payment-status-badge">Refunded</span>',
            '<span class="badge badge-default order-shipping-status-badge">not_registered</span>',
        ];
    }

    private static function dispatchListActionWithListView(string $listView): ResponseInterface
    {
        return self::dispatchRequestWithQueryParameters(['id' => self::ORDER_STORAGE_PID, 'listView' => $listView]);
    }
}
