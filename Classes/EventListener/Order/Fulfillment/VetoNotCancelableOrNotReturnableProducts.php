<?php

declare(strict_types=1);

namespace Extcode\Cart\EventListener\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\OrderReturnType;
use Extcode\Cart\Event\Order\BeforeOrderReturnCreationEvent;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

final readonly class VetoNotCancelableOrNotReturnableProducts
{
    private const LANGUAGE_KEY_PREFIX = 'tx_cart.backend.order.order_return.veto.';

    public function __invoke(BeforeOrderReturnCreationEvent $event): void
    {
        $orderReturn = $event->getOrderReturn();
        $orderProductQuantities = $event->getOrderProductQuantities();
        foreach ($orderReturn->products as $orderReturnProduct) {
            $orderProductQuantity = $orderProductQuantities->findByOrderProductUid($orderReturnProduct->orderProductUid);
            if ($orderProductQuantity === null) {
                continue;
            }
            if ($orderReturn->type === OrderReturnType::Cancellation && !$orderProductQuantity->isCancelable) {
                $event->veto(self::translate('not_cancelable'));

                return;
            }
            if ($orderReturn->type === OrderReturnType::Return && !$orderProductQuantity->isReturnable) {
                $event->veto(self::translate('not_returnable'));

                return;
            }
        }
    }

    private static function translate(string $key): string
    {
        return LocalizationUtility::translate(self::LANGUAGE_KEY_PREFIX . $key, 'Cart') ?? self::LANGUAGE_KEY_PREFIX . $key;
    }
}
