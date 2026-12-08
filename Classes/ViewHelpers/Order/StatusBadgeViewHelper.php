<?php

declare(strict_types=1);

namespace Extcode\Cart\ViewHelpers\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ServiceType;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Renders a payment or shipping status as badge of the TYPO3 backend, which
 * follows its light and dark mode. Status of other extensions are gray.
 *
 * <cart:order.statusBadge serviceType="payment" status="{orderItem.payment.status}"/>
 *
 * @internal
 */
final class StatusBadgeViewHelper extends AbstractViewHelper
{
    private const BADGE_CLASSES = [
        'payment' => [
            PaymentStatus::OPEN => 'badge-danger',
            PaymentStatus::PENDING => 'badge-warning',
            PaymentStatus::PAID => 'badge-success',
        ],
        'shipping' => [
            ShippingStatus::OPEN => 'badge-danger',
            ShippingStatus::ON_HOLD => 'badge-warning',
            ShippingStatus::IN_PROCESS => 'badge-warning',
            ShippingStatus::PARTIALLY_SHIPPED => 'badge-warning',
            ShippingStatus::SHIPPED => 'badge-success',
        ],
    ];

    protected $escapeOutput = false;

    public function __construct(
        private readonly OrderStatusRegistry $orderStatusRegistry,
    ) {
    }

    public function initializeArguments(): void
    {
        $this->registerArgument('serviceType', 'string', 'The service type, "payment" or "shipping".', true);
        $this->registerArgument('status', 'string', 'The identifier of the status.', true);
    }

    public function render(): string
    {
        $serviceTypeValue = $this->arguments['serviceType'];
        assert(is_string($serviceTypeValue));
        $serviceType = ServiceType::from($serviceTypeValue);

        // e.g. null for an order without payment
        $identifier = $this->arguments['status'];
        if (!is_string($identifier) || $identifier === '') {
            return '';
        }

        $label = $this->orderStatusRegistry->getStatus($serviceType, $identifier)?->getLocalizedLabel() ?? $identifier;
        $badgeClass = self::BADGE_CLASSES[$serviceType->value][$identifier] ?? 'badge-default';

        return '<span class="badge ' . $badgeClass . ' order-' . $serviceType->value . '-status-badge">'
            . htmlspecialchars($label, ENT_QUOTES | ENT_HTML5)
            . '</span>';
    }
}
