<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Log\LogServiceInterface;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\History\OrderChangeContext;
use Extcode\Cart\Domain\Order\History\OrderChangeContextFactory;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * @internal
 */
abstract class AbstractFulfillmentController extends AbstractStatusController
{
    public function __construct(
        StatusChangeService $statusChangeService,
        LogServiceInterface $logService,
        private readonly Features $features,
        private readonly OrderChangeContextFactory $orderChangeContextFactory,
    ) {
        parent::__construct($statusChangeService, $logService);
    }

    protected function createOrderChangeContext(): OrderChangeContext
    {
        return $this->orderChangeContextFactory->fromRequest($this->request);
    }

    protected function isFulfillmentEnabled(): bool
    {
        if ($this->features->isFeatureEnabled(FulfillmentFeatureToggle::NAME)) {
            return true;
        }

        $this->addFlashMessage(
            self::translate('tx_cart.controller.order.action.fulfillment_disabled'),
            '',
            ContextualFeedbackSeverity::ERROR
        );

        return false;
    }

    protected function reportShippingStatusChange(?StatusChangeResult $shippingStatusChange, Item $orderItem): void
    {
        $shipping = $orderItem->getShipping();
        if ($shippingStatusChange === null || $shipping === null) {
            return;
        }

        $this->reportStatusChangeOfService(
            $shippingStatusChange,
            $shipping,
            $shippingStatusChange->orderChange->newValue ?? '',
            'shipping'
        );
    }

    protected function reportPaymentStatusChange(?StatusChangeResult $paymentStatusChange, Item $orderItem): void
    {
        $payment = $orderItem->getPayment();
        if ($paymentStatusChange === null || $payment === null) {
            return;
        }

        $this->reportStatusChangeOfService(
            $paymentStatusChange,
            $payment,
            $paymentStatusChange->orderChange->newValue ?? '',
            'payment'
        );
    }

    /**
     * @param list<int> $orderProductUids
     *
     * @return list<string>
     */
    protected static function findProductTitles(Item $orderItem, array $orderProductUids): array
    {
        $titles = [];
        foreach ($orderItem->getProducts() as $orderProduct) {
            if (in_array($orderProduct->getUid(), $orderProductUids, true)) {
                $titles[] = $orderProduct->getTitle();
            }
        }

        return $titles;
    }
}
