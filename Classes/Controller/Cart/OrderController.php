<?php

declare(strict_types=1);

namespace Extcode\Cart\Controller\Cart;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Model\Cart\ServiceInterface;
use Extcode\Cart\Domain\Model\Order\BillingAddress;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Model\Order\ShippingAddress;
use Extcode\Cart\Domain\Validator\OrderItemValidator;
use Extcode\Cart\Event\Order\CreateEvent;
use Extcode\Cart\Event\Order\FinishEvent;
use Extcode\Cart\Event\Order\NumberGeneratorEvent;
use Extcode\Cart\Event\Order\PaymentEvent;
use Extcode\Cart\Event\Order\StockEvent;
use Extcode\Cart\Event\ProcessOrderCheckStockEvent;
use Extcode\Cart\Utility\ArrayUtility;
use Extcode\Cart\Validation\Validator\EmptyValidator;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Extbase\Validation\Validator\AbstractGenericObjectValidator;
use TYPO3\CMS\Extbase\Validation\Validator\ConjunctionValidator;
use TYPO3\CMS\Extbase\Validation\Validator\GenericObjectValidator;

class OrderController extends ActionController
{
    public function initializeCreateAction(): void
    {
        foreach (['orderItem', 'billingAddress', 'shippingAddress'] as $argumentName) {
            if (!$this->arguments->hasArgument($argumentName)) {
                continue;
            }
            $this->setDynamicValidationsForArgument($argumentName);

            $this->arguments->getArgument($argumentName)
                ->getPropertyMappingConfiguration()
                ->setTargetTypeForSubProperty('additional', 'array')
            ;
        }
    }

    public function createAction(
        ?Item $orderItem = null,
        ?BillingAddress $billingAddress = null,
        #[IgnoreValidation]
        ?ShippingAddress $shippingAddress = null
    ): ResponseInterface {
        $this->restoreSession();

        if ($billingAddress instanceof BillingAddress) {
            $this->sessionHandler->writeAddress('billing_address_' . $this->settings['cart']['pid'], $billingAddress);
        } else {
            $billingAddress = $this->sessionHandler->restoreAddress('billing_address_' . $this->settings['cart']['pid']);
        }
        if ($shippingAddress instanceof ShippingAddress) {
            $this->sessionHandler->writeAddress('shipping_address_' . $this->settings['cart']['pid'], $shippingAddress);
        } else {
            $shippingAddress = $this->sessionHandler->restoreAddress('shipping_address_' . $this->settings['cart']['pid']);
        }

        if (($orderItem instanceof Item) === false
                || ($billingAddress instanceof BillingAddress) === false
            || $this->cart->getCount() === 0
        ) {
            return $this->redirect('show', 'Cart\Cart');
        }

        if ($orderItem->isShippingSameAsBilling() === false
                && ($shippingAddress instanceof ShippingAddress) === false
        ) {
            return $this->redirect('show', 'Cart\Cart');
        }

        $processOrderCheckStockEvent = new ProcessOrderCheckStockEvent($this->cart);
        $this->eventDispatcher->dispatch($processOrderCheckStockEvent);

        if (!$processOrderCheckStockEvent->isEveryProductAvailable()) {
            $insufficientStockMessages = $processOrderCheckStockEvent->getInsufficientStockMessages();

            foreach ($insufficientStockMessages as $insufficientStockMessage) {
                $insufficientStockMessage->setStoreInSession(true);
                $this->getFlashMessageQueue()->enqueue($insufficientStockMessage);
            }

            return $this->redirect('show', 'Cart\Cart');
        }

        $orderItem->setCartPid($this->getCartPidFromSettings());

        // add billing and shipping address to order
        $storagePid = $this->getOrderPidFromSettings();
        $billingAddress->setPid($storagePid);
        $orderItem->setBillingAddress($billingAddress);

        if ($orderItem->isShippingSameAsBilling()) {
            $shippingAddress = null;
            $orderItem->removeShippingAddress();
        } else {
            if (($shippingAddress instanceof ShippingAddress) === false) {
                $shippingAddress = new ShippingAddress();
            }
            $shippingAddress->setPid($storagePid);
            $orderItem->setShippingAddress($shippingAddress);
        }

        $isPropagationStopped = $this->dispatchOrderCreateEvents($orderItem);

        if ($isPropagationStopped) {
            $this->dispatchModifyViewEvent();
            // @todo Check the Response Type
            return $this->htmlResponse();
        }

        $this->view->assign('cart', $this->cart);
        $this->view->assign('orderItem', $orderItem);

        $successRedirectUrl = $this->getSuccessRedirectUrl();
        if ($successRedirectUrl !== null) {
            return $this->redirectToUri($successRedirectUrl);
        }

        $this->dispatchModifyViewEvent();

        return $this->htmlResponse();
    }

    public function showAction(Item $orderItem): ResponseInterface
    {
        $this->view->assign('orderItem', $orderItem);

        $this->dispatchModifyViewEvent();

        return $this->htmlResponse();
    }

    public function setDynamicValidationsForArgument(string $argumentName): void
    {
        if (isset($this->settings['validation'][$argumentName]['fields'])) {
            $fields = $this->settings['validation'][$argumentName]['fields'];

            foreach ($fields as $propertyName => $fieldConf) {
                $additionalValidators = is_array($fieldConf) && is_array($fieldConf['additionalValidators'] ?? null)
                    ? $fieldConf['additionalValidators']
                    : [];

                foreach ([$fieldConf, ...array_values($additionalValidators)] as $validatorConf) {
                    $this->setDynamicValidation(
                        $argumentName,
                        $propertyName,
                        [
                            'validator' => $validatorConf['validator'],
                            'options' => is_array($validatorConf['options'] ?? null)
                                ? $validatorConf['options']
                                : [],
                        ]
                    );
                }
            }
        }
    }

    protected function getErrorFlashMessage(): bool|string
    {
        return LocalizationUtility::translate(
            'tx_cart.error.validation',
            'Cart'
        ) ?? false;
    }

    /**
     * Sets the dynamic validation rules.
     */
    protected function setDynamicValidation(
        string $argumentName,
        string $propertyName,
        array $validatorConf
    ): void {
        // build custom validation chain
        $validatorResolver = $this->validatorResolver;

        if ($validatorConf['validator'] === 'Empty') {
            $validatorConf['validator'] = EmptyValidator::class;
        }

        $propertyValidator = $validatorResolver->createValidator(
            $validatorConf['validator'],
            $validatorConf['options']
        );

        if ($argumentName === 'orderItem') {
            $modelValidator = $validatorResolver->createValidator(OrderItemValidator::class);
        } else {
            $modelValidator = $validatorResolver->createValidator(GenericObjectValidator::class);
        }

        if (!$modelValidator instanceof AbstractGenericObjectValidator) {
            return;
        }

        $modelValidator->addPropertyValidator(
            $propertyName,
            $propertyValidator
        );

        $conjunctionValidator = $this->arguments->getArgument($argumentName)->getValidator();
        if ($conjunctionValidator instanceof ConjunctionValidator) {
            $conjunctionValidator->addValidator($modelValidator);
        }
    }

    protected function dispatchOrderCreateEvents(Item $orderItem): bool
    {
        $createEvent = new CreateEvent($this->cart, $orderItem, $this->configurations);
        $this->eventDispatcher->dispatch($createEvent);
        if ($createEvent->isPropagationStopped()) {
            return true;
        }

        $onlyGenerateNumberOfType = [];
        if (!empty($this->configurations['autoGenerateNumbers'])) {
            $onlyGenerateNumberOfType = array_map(trim(...), explode(',', (string) $this->configurations['autoGenerateNumbers']));
        }
        $generateNumbersEvent = new NumberGeneratorEvent($this->cart, $orderItem, $this->configurations);
        $generateNumbersEvent->setOnlyGenerateNumberOfType($onlyGenerateNumberOfType);
        $this->eventDispatcher->dispatch($generateNumbersEvent);
        if ($generateNumbersEvent->isPropagationStopped()) {
            return true;
        }

        $stockEvent = new StockEvent($this->cart, $orderItem, $this->configurations);
        $this->eventDispatcher->dispatch($stockEvent);
        if ($stockEvent->isPropagationStopped()) {
            return true;
        }

        $paymentEvent = new PaymentEvent($this->cart, $orderItem, $this->configurations);
        $this->eventDispatcher->dispatch($paymentEvent);
        if ($paymentEvent->isPropagationStopped()) {
            return true;
        }

        $finishEvent = new FinishEvent($this->cart, $orderItem, $this->configurations);
        $this->eventDispatcher->dispatch($finishEvent);

        return (bool) ($finishEvent->isPropagationStopped());
    }

    /**
     * @return null|string the URL of "redirects.success.url" of the payment method of the cart, null without
     */
    private function getSuccessRedirectUrl(): ?string
    {
        $paymentMethods = $this->paymentMethodsLoader->getPaymentMethods($this->cart);
        $paymentMethod = $paymentMethods[$this->cart->getPayment()->getId()] ?? null;
        if (!$paymentMethod instanceof ServiceInterface) {
            return null;
        }

        $url = ArrayUtility::getValueByPathWithFallback($paymentMethod->getConfig(), 'redirects/success/url');

        return is_string($url) && trim($url) !== '' ? trim($url) : null;
    }

    /**
     * @return int<0, max>
     */
    private function getOrderPidFromSettings(): int
    {
        $orderPid = (int) ($this->settings['order']['pid'] ?? 0);

        if ($orderPid < 0) {
            $orderPid = 0;
        }

        return $orderPid;
    }

    private function getCartPidFromSettings(): int
    {
        return (int) $this->settings['cart']['pid'];
    }
}
