<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * @internal
 */
final readonly class LabelContext
{
    public function __construct(
        public Site $siteOfOrder,
    ) {
    }

    public function getSetting(string $identifier): string
    {
        $value = $this->siteOfOrder->getSettings()->get($identifier);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    public function isSettingEnabled(string $identifier): bool
    {
        return (bool) $this->siteOfOrder->getSettings()->get($identifier);
    }
}
