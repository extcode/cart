<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Controller\Backend\ActionController;
use Extcode\Cart\Domain\Log\LogServiceInterface;
use Extcode\Cart\Domain\Log\Model\Log;
use Extcode\Cart\Domain\Model\Order\AbstractService;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Status\StatusChangeOutcome;
use Extcode\Cart\Domain\Order\Status\StatusChangeResult;
use Extcode\Cart\Domain\Order\Status\StatusChangeService;
use Extcode\Cart\Event\Order\UpdateServiceEvent;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

abstract class AbstractStatusController extends ActionController
{
    public function __construct(
        private readonly StatusChangeService $statusChangeService,
        private readonly LogServiceInterface $logService,
    ) {
    }

    /**
     * @param 'payment'|'shipping' $serviceName
     */
    protected function changeStatus(AbstractService $service, string $status, string $fromStatus, string $serviceName): ResponseInterface
    {
        $orderItem = self::getOrderItemOfService($service);

        $result = $this->statusChangeService->change($service, $status, $fromStatus, request: $this->request);
        $this->reportStatusChangeOfService($result, $service, $status, $serviceName);

        return $this->redirectToOrder($orderItem);
    }

    /**
     * @param 'payment'|'shipping' $serviceName
     */
    protected function reportStatusChangeOfService(StatusChangeResult $result, AbstractService $service, string $status, string $serviceName): void
    {
        if ($result->isChanged()) {
            $this->logService->write(
                Log::info(
                    (int) self::getOrderItemOfService($service)->getUid(),
                    'update' . ucfirst($serviceName),
                    ucfirst($serviceName) . ' was set to ' . $status . '.',
                    [
                        'time' => time(),
                    ]
                )
            );

            $this->eventDispatcher->dispatch(new UpdateServiceEvent($service));
        }

        $this->addFlashMessagesOfStatusChange($result, $status, 'tx_cart.controller.order.action.update_' . $serviceName . '_action.');
    }

    protected function addFlashMessagesOfStatusChange(StatusChangeResult $result, string $status, string $labelPrefix): void
    {
        match ($result->outcome) {
            StatusChangeOutcome::Changed => $this->addFlashMessage(
                self::translate($labelPrefix . 'success')
            ),
            StatusChangeOutcome::Unchanged => $this->addFlashMessage(
                self::translate($labelPrefix . 'unchanged'),
                '',
                ContextualFeedbackSeverity::INFO
            ),
            StatusChangeOutcome::Stale => $this->addFlashMessage(
                self::translate($labelPrefix . 'stale'),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
            StatusChangeOutcome::UnknownStatus => $this->addFlashMessage(
                self::translate($labelPrefix . 'unknown_status', [$status]),
                '',
                ContextualFeedbackSeverity::ERROR
            ),
            StatusChangeOutcome::Vetoed => $this->addFlashMessage(
                self::translate($labelPrefix . 'vetoed', [$result->vetoReason]),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
            StatusChangeOutcome::NotAllowed => $this->addFlashMessage(
                self::translate($labelPrefix . 'not_allowed', [$status]),
                '',
                ContextualFeedbackSeverity::WARNING
            ),
        };

        // e.g. an email which could not be sent, the status is changed anyway
        foreach ($result->errors as $error) {
            $this->addFlashMessage($error, '', ContextualFeedbackSeverity::ERROR);
        }
    }

    protected function redirectToOrder(Item $orderItem): ResponseInterface
    {
        return $this->redirect('show', 'Backend\Order\Order', null, ['orderItem' => $orderItem]);
    }

    /**
     * @param list<string> $arguments
     */
    protected static function translate(string $key, array $arguments = []): string
    {
        return LocalizationUtility::translate($key, 'Cart', $arguments) ?? $key;
    }

    private static function getOrderItemOfService(AbstractService $service): Item
    {
        $orderItem = $service->getItem();
        if ($orderItem === null || $orderItem->getUid() === null) {
            throw new InvalidArgumentException('Method should only called for persisted orders.', 1774715307);
        }

        return $orderItem;
    }
}
