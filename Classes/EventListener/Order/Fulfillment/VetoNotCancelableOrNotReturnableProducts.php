<?php

declare(strict_types=1);

namespace Extcode\Cart\EventListener\Order\Fulfillment;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Event\Order\BeforeReversalCreationEvent;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * @internal
 */
final readonly class VetoNotCancelableOrNotReturnableProducts
{
    private const LANGUAGE_KEY_PREFIX = 'tx_cart.backend.order.reversal.veto.';

    public function __invoke(BeforeReversalCreationEvent $event): void
    {
        $reversal = $event->getReversal();
        $orderProductQuantities = $event->getOrderProductQuantities();
        foreach ($reversal->products as $reversalProduct) {
            $orderProductQuantity = $orderProductQuantities->findByOrderProductUid($reversalProduct->orderProductUid);
            if ($orderProductQuantity === null) {
                continue;
            }
            if ($reversal->type === ReversalType::Cancellation && !$orderProductQuantity->isCancelable) {
                $event->veto(self::translate('not_cancelable'));

                return;
            }
            if ($reversal->type === ReversalType::Return && !$orderProductQuantity->isReturnable) {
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
