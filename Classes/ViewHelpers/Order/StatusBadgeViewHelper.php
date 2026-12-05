<?php

declare(strict_types=1);

namespace Extcode\Cart\ViewHelpers\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Renders a payment or shipping status as badge of the TYPO3 backend, which
 * follows its light and dark mode. Status of other extensions are gray.
 *
 * <cart:order.statusBadge serviceType="payment" status="{orderItem.payment.status}"/>
 */
final class StatusBadgeViewHelper extends AbstractViewHelper
{
    private const BADGE_CLASSES = [
        'payment' => [
            'open' => 'badge-danger',
            'pending' => 'badge-warning',
            'paid' => 'badge-success',
        ],
        'shipping' => [
            'open' => 'badge-danger',
            'on_hold' => 'badge-warning',
            'in_process' => 'badge-warning',
            'shipped' => 'badge-success',
        ],
    ];

    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('serviceType', 'string', 'The service type, "payment" or "shipping".', true);
        $this->registerArgument('status', 'string', 'The identifier of the status.', true);
    }

    public function render(): string
    {
        $serviceType = $this->arguments['serviceType'];
        if (!is_string($serviceType) || !isset(self::BADGE_CLASSES[$serviceType])) {
            return '';
        }

        // e.g. null for an order without payment
        $identifier = $this->arguments['status'];
        if (!is_string($identifier) || $identifier === '') {
            return '';
        }

        $label = LocalizationUtility::translate('tx_cart_domain_model_order_' . $serviceType . '.status.' . $identifier, 'Cart') ?? $identifier;
        $badgeClass = self::BADGE_CLASSES[$serviceType][$identifier] ?? 'badge-default';

        return '<span class="badge ' . $badgeClass . ' order-' . $serviceType . '-status-badge">'
            . htmlspecialchars($label, ENT_QUOTES | ENT_HTML5)
            . '</span>';
    }
}
