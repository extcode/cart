<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The settings of the site set extcode/cart-fulfillment of the site of the
 * storage page of an order; without the set the defaults apply.
 *
 * @internal
 */
final readonly class RefundSettings
{
    private const PREFIX = 'extcode.cart.refund.';

    public function __construct(
        private SiteFinder $siteFinder,
    ) {
    }

    public function areUnpaidOrdersRefundable(int $orderItemPid): bool
    {
        return (bool) $this->getSetting($orderItemPid, 'unpaidOrders', false);
    }

    /**
     * The highest shipping costs to suggest, e.g. those of the cheapest
     * standard delivery; null suggests the full shipping costs.
     */
    public function getShippingAmount(int $orderItemPid): ?float
    {
        $shippingAmount = $this->getSetting($orderItemPid, 'shippingAmount', '');

        return is_numeric($shippingAmount) ? max(0.0, (float) $shippingAmount) : null;
    }

    private function getSetting(int $orderItemPid, string $name, mixed $default): mixed
    {
        $settings = $this->findSiteSettings($orderItemPid);

        return $settings === null ? $default : $settings->get(self::PREFIX . $name, $default);
    }

    private function findSiteSettings(int $orderItemPid): ?SiteSettings
    {
        try {
            return $this->siteFinder->getSiteByPageId($orderItemPid)->getSettings();
        } catch (SiteNotFoundException) {
            return null;
        }
    }
}
