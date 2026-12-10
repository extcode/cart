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
use Extcode\Cart\Domain\Model\Cart\Cart;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\OrderProductQuantityCalculator;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNotePdfRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundProviderCollector;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatus;
use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\ShippingLabelOverview;
use Extcode\Cart\Domain\Order\History\OrderHistoryService;
use Extcode\Cart\Domain\Order\Status\OrderStatusRegistry;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ServiceType;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use Extcode\Cart\Domain\Repository\Order\ItemRepository;
use Extcode\Cart\Event\Order\ExportEvent;
use Extcode\Cart\Event\Order\NumberGeneratorEvent;
use Extcode\Cart\Event\Template\Components\ModifyButtonBarEvent;
use Extcode\Cart\Event\Template\Components\ModifyModuleTemplateEvent;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Pagination\SimplePagination;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Attribute\IgnoreValidation;
use TYPO3\CMS\Extbase\Pagination\QueryResultPaginator;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use stdClass;

class OrderController extends ActionController
{
    /**
     * Search arguments of the order list, e.g. search[paymentStatus]=paid in
     * the URL of the module.
     */
    public const ALLOWED_SEARCH_ARGUMENTS = [
        'customer',
        'orderNumber',
        'orderDateStart',
        'orderDateEnd',
        'invoiceNumber',
        'invoiceDateStart',
        'invoiceDateEnd',
        'paymentStatus',
        'shippingStatus',
    ];

    private const LANG_FILE = 'LLL:EXT:cart/Resources/Private/Language/locallang.xlf:';

    private const LIST_VIEW_CLASSIC = 'classic';

    private const LIST_VIEW_COMPACT = 'compact';

    /**
     * Integrators may have overridden the templates of the classic view.
     *
     * TODO: 13.0.0 Switch the default to the compact view, see Deprecation #926.
     */
    private const DEFAULT_LIST_VIEW = self::LIST_VIEW_CLASSIC;

    /**
     * @var array<string, string>
     */
    protected array $searchArguments = [];

    private string $listView = self::DEFAULT_LIST_VIEW;

    private ModuleTemplate $moduleTemplate;

    public function __construct(
        protected readonly ModuleTemplateFactory $moduleTemplateFactory,
        protected readonly IconFactory $iconFactory,
        protected readonly PersistenceManager $persistenceManager,
        protected readonly ItemRepository $itemRepository,
        private readonly PageRenderer $pageRenderer,
        private readonly ComponentFactory $componentFactory,
        private readonly OrderStatusRegistry $orderStatusRegistry,
        private readonly OrderHistoryService $orderHistoryService,
        private readonly Features $features,
        private readonly ShipmentRepository $shipmentRepository,
        private readonly ReversalRepository $reversalRepository,
        private readonly RefundRepository $refundRepository,
        private readonly CreditNotePdfRepository $creditNotePdfRepository,
        private readonly RefundProviderCollector $refundProviderCollector,
        private readonly OrderProductQuantityCalculator $orderProductQuantityCalculator,
        private readonly ShippingLabelOverview $shippingLabelOverview,
    ) {
    }

    public function initializeListAction(): void
    {
        $moduleData = $this->request->getAttribute('moduleData');
        if (!$moduleData instanceof ModuleData) {
            return;
        }

        if ($this->request->hasArgument('resetSearch')) {
            $moduleData->set('search', []);
            $this->getBackendUser()->pushModuleData($moduleData->getModuleIdentifier(), $moduleData->toArray());
        }

        // the BackendModuleValidator stores a listView of the request in the module data, also an unknown one
        if ($moduleData->clean('listView', ['', self::LIST_VIEW_CLASSIC, self::LIST_VIEW_COMPACT])) {
            $this->getBackendUser()->pushModuleData($moduleData->getModuleIdentifier(), $moduleData->toArray());
        }

        $this->searchArguments = self::getSearchArgumentsOfModuleData($moduleData);
        $chosenListView = $moduleData->get('listView', '');
        $this->listView = is_string($chosenListView) && $chosenListView !== '' ? $chosenListView : self::DEFAULT_LIST_VIEW;
    }

    /**
     * The export uses the search of the order list, which is saved in the ModuleData of the backend user.
     */
    public function initializeExportAction(): void
    {
        $moduleData = $this->request->getAttribute('moduleData');
        if (!$moduleData instanceof ModuleData) {
            return;
        }

        $this->searchArguments = self::getSearchArgumentsOfModuleData($moduleData);
    }

    public function listAction(int $currentPage = 1): ResponseInterface
    {
        $this->moduleTemplate = $this->moduleTemplateFactory->create($this->request);

        $this->setDocHeader($this->dispatchModifyButtonBarEvent());
        $this->addBackendAssets();

        $this->moduleTemplate->assign('settings', $this->settings);
        $this->moduleTemplate->assign('searchArguments', $this->searchArguments);

        $itemsPerPage = (isset($this->settings['itemsPerPage']) && is_numeric($this->settings['itemsPerPage'])) ? (int) $this->settings['itemsPerPage'] : 20;

        $orderItems = $this->itemRepository->findAll($this->searchArguments);
        $arrayPaginator = new QueryResultPaginator(
            $orderItems,
            $currentPage,
            $itemsPerPage
        );
        $pagination = new SimplePagination($arrayPaginator);
        $this->moduleTemplate->assignMultiple(
            [
                'orderItems' => $orderItems,
                'paginator' => $arrayPaginator,
                'pagination' => $pagination,
                'pages' => range(1, $pagination->getLastPageNumber()),
            ]
        );

        $this->moduleTemplate->assign('paymentStatus', $this->getPaymentStatus());
        $this->moduleTemplate->assign('shippingStatus', $this->getShippingStatus());

        $pdfRendererInstalled = ExtensionManagementUtility::isLoaded('cart_pdf');
        $this->moduleTemplate->assign('pdfRendererInstalled', $pdfRendererInstalled);

        $this->addListViewButton();
        $this->dispatchModifyModuleTemplateEvent();

        return $this->moduleTemplate->renderResponse(
            $this->listView === self::LIST_VIEW_COMPACT ? 'Backend/Order/Order/ListCompact' : 'Backend/Order/Order/List'
        );
    }

    public function showAction(
        #[IgnoreValidation]
        Item $orderItem
    ): ResponseInterface {
        $this->moduleTemplate = $this->moduleTemplateFactory->create($this->request);
        $this->setDocHeader($this->dispatchModifyButtonBarEvent($orderItem));

        $this->addBackendAssets();

        $this->moduleTemplate->assign('settings', $this->settings);
        $this->moduleTemplate->assign('orderItem', $orderItem);

        $this->moduleTemplate->assign('paymentStatusOptions', $this->getPaymentStatusOptions($orderItem));
        $this->moduleTemplate->assign('shippingStatusOptions', $this->getShippingStatusOptions($orderItem));
        if ($this->isFulfillmentEnabled()) {
            $this->assignShipments($orderItem);
            $this->assignReversals($orderItem);
            $this->assignRefunds($orderItem);
        }
        $this->moduleTemplate->assign(
            'orderHistory',
            $this->orderHistoryService->getEntries((int) $orderItem->getUid())
        );

        $pdfRendererInstalled = ExtensionManagementUtility::isLoaded('cart_pdf');
        $this->moduleTemplate->assign('pdfRendererInstalled', $pdfRendererInstalled);

        $this->dispatchModifyModuleTemplateEvent();

        return $this->moduleTemplate->renderResponse('Backend/Order/Order/Show');
    }

    public function exportAction(): ResponseInterface
    {
        $exportEvent = new ExportEvent(
            $this->request,
            $this->settings,
            $this->searchArguments
        );

        $this->eventDispatcher->dispatch($exportEvent);

        $response = $exportEvent->getResponse();
        if (!$response instanceof ResponseInterface) {
            throw new RuntimeException(
                'There is no EventListener for the ExportEvent, which exports the orders in the format "' . $this->request->getFormat() . '".',
                1794833771
            );
        }

        return $response;
    }

    public function generateNumberAction(Item $orderItem, string $numberType): ResponseInterface
    {
        $getNumber = 'get' . ucfirst($numberType) . 'Number';

        if (!$orderItem->$getNumber()) {
            $dummyCart = new Cart([]);
            $createEvent = new NumberGeneratorEvent($dummyCart, $orderItem, $this->pluginSettings);
            $createEvent->setOnlyGenerateNumberOfType([$numberType]);
            $this->eventDispatcher->dispatch($createEvent);

            $msg = LocalizationUtility::translate(
                'tx_cart.controller.order.action.generate_number_action.' . $numberType . '.success',
                'Cart',
                [
                    0 => $createEvent->getOrderItem()->$getNumber(),
                ]
            );

            $this->addFlashMessage($msg);
        } else {
            $msg = LocalizationUtility::translate(
                'tx_cart.controller.order.action.generate_number_action.' . $numberType . '.already_generated',
                'Cart'
            );

            $this->addFlashMessage($msg, '', ContextualFeedbackSeverity::ERROR);
        }

        return $this->redirect('show', 'Backend\Order\Order', null, ['orderItem' => $orderItem]);
    }

    public function getPaymentStatus(): array
    {
        $paymentStatusArray = [];

        $paymentStatus = new stdClass();
        $paymentStatus->key = '';
        $paymentStatus->value = LocalizationUtility::translate(
            'tx_cart_domain_model_order_payment.status.all',
            'Cart'
        );
        $paymentStatusArray[] = $paymentStatus;

        foreach ($this->orderStatusRegistry->getLocalizedLabels(ServiceType::Payment) as $identifier => $label) {
            $paymentStatus = new stdClass();
            $paymentStatus->key = $identifier;
            $paymentStatus->value = $label;
            $paymentStatusArray[] = $paymentStatus;
        }

        return $paymentStatusArray;
    }

    public function getShippingStatus(): array
    {
        $shippingStatusArray = [];

        $shippingStatus = new stdClass();
        $shippingStatus->key = '';
        $shippingStatus->value = LocalizationUtility::translate(
            'tx_cart_domain_model_order_shipping.status.all',
            'Cart'
        );
        $shippingStatusArray[] = $shippingStatus;

        foreach ($this->orderStatusRegistry->getLocalizedLabels(ServiceType::Shipping) as $identifier => $label) {
            $shippingStatus = new stdClass();
            $shippingStatus->key = $identifier;
            $shippingStatus->value = $label;
            $shippingStatusArray[] = $shippingStatus;
        }

        return $shippingStatusArray;
    }

    protected function initializeAction(): void
    {
        parent::initializeAction();

        if ($this->request->hasArgument('search')) {
            $searchArguments = $this->request->getArgument('search');
            $this->searchArguments = self::filterSearchArguments(is_array($searchArguments) ? $searchArguments : []);
        }
    }

    protected function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    protected function getBackendUser(): BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'];
        assert($backendUser instanceof BackendUserAuthentication);

        return $backendUser;
    }

    /**
     * @return array<string, string>
     */
    private function getPaymentStatusOptions(Item $orderItem): array
    {
        $paymentStatus = $orderItem->getPayment()?->getStatus();
        $paymentStatusOptions = $this->orderStatusRegistry->getLocalizedLabels(ServiceType::Payment, $paymentStatus);

        // derived from the refunds, an editor refunds by creating a refund
        if ($this->isFulfillmentEnabled()) {
            foreach ([PaymentStatus::PARTIALLY_REFUNDED, PaymentStatus::REFUNDED] as $derivedStatus) {
                if ($paymentStatus !== $derivedStatus) {
                    unset($paymentStatusOptions[$derivedStatus]);
                }
            }
        }

        return $paymentStatusOptions;
    }

    /**
     * @return array<string, string>
     */
    private function getShippingStatusOptions(Item $orderItem): array
    {
        $shippingStatus = $orderItem->getShipping()?->getStatus();
        $shippingStatusOptions = $this->orderStatusRegistry->getLocalizedLabels(ServiceType::Shipping, $shippingStatus);

        // derived from the shipments, an editor ships by choosing "shipped" or by creating a shipment
        if ($this->isFulfillmentEnabled() && $shippingStatus !== ShippingStatus::PARTIALLY_SHIPPED) {
            unset($shippingStatusOptions[ShippingStatus::PARTIALLY_SHIPPED]);
        }

        return $shippingStatusOptions;
    }

    private function isFulfillmentEnabled(): bool
    {
        return $this->features->isFeatureEnabled(FulfillmentFeatureToggle::NAME);
    }

    private function assignShipments(Item $orderItem): void
    {
        $orderProductsByUid = [];
        foreach ($orderItem->getProducts() as $orderProduct) {
            $orderProductsByUid[(int) $orderProduct->getUid()] = $orderProduct;
        }

        $shipmentStatusOptions = $this->orderStatusRegistry->getLocalizedLabels(ServiceType::Shipment);
        $newShipmentStatusOptions = $shipmentStatusOptions;
        unset($newShipmentStatusOptions[ShipmentStatus::CANCELED]);
        $shipments = $this->shipmentRepository->findByOrderItem((int) $orderItem->getUid());

        $this->moduleTemplate->assignMultiple([
            'fulfillmentEnabled' => true,
            'shipments' => $shipments,
            'orderProductQuantities' => $this->orderProductQuantityCalculator->calculateForOrderItem((int) $orderItem->getUid()),
            'orderProductsByUid' => $orderProductsByUid,
            'shipmentStatusOptions' => $shipmentStatusOptions,
            'newShipmentStatusOptions' => $newShipmentStatusOptions,
            'shippedShipmentStatuses' => implode(',', ShipmentStatus::SHIPPED_STATUSES),
            'shipmentCorrectionConfirmation' => ShipmentController::getCorrectionConfirmation($orderItem),
        ]);
        $this->moduleTemplate->assignMultiple($this->shippingLabelOverview->getTemplateVariables($orderItem, $shipments));
        $this->pageRenderer->loadJavaScriptModule('@extcode/cart/shipment-correction.js');
    }

    private function assignRefunds(Item $orderItem): void
    {
        $reversalLabels = [];
        foreach ($this->reversalRepository->findByOrderItem((int) $orderItem->getUid()) as $reversal) {
            $identifier = $reversal->returnNumber !== '' ? $reversal->returnNumber : '#' . $reversal->uid;
            $reversalLabels[$reversal->uid] = LocalizationUtility::translate(
                'tx_cart.backend.order.history.subject.' . $reversal->type->value,
                'Cart',
                [$identifier]
            ) ?? $identifier;
        }

        $refunds = $this->refundRepository->findByOrderItem((int) $orderItem->getUid());
        $refundsWithCreditNotePdf = [];
        foreach ($refunds as $refund) {
            $refundsWithCreditNotePdf[$refund->uid] = $this->creditNotePdfRepository->findByRefund($refund) !== [];
        }

        $this->moduleTemplate->assignMultiple([
            'refunds' => $refunds,
            'refundsWithCreditNotePdf' => $refundsWithCreditNotePdf,
            'refundProviders' => $this->refundProviderCollector->collect($orderItem),
            'refundStatusOptions' => $this->orderStatusRegistry->getLocalizedLabels(ServiceType::Refund),
            'reversalLabels' => $reversalLabels,
        ]);
    }

    private function assignReversals(Item $orderItem): void
    {
        $returnStatusOptions = $this->orderStatusRegistry->getLocalizedLabels(ServiceType::Return);
        $newReturnStatusOptions = $returnStatusOptions;
        unset($newReturnStatusOptions[ReturnStatus::REJECTED]);

        $itemConditionOptions = ['' => LocalizationUtility::translate('tx_cart.backend.order.reversals.condition.unknown', 'Cart') ?? ''];
        foreach (ItemCondition::cases() as $itemCondition) {
            $itemConditionOptions[$itemCondition->value] = LocalizationUtility::translate(
                'LLL:EXT:cart/Resources/Private/Language/locallang_db.xlf:tx_cart_domain_model_order_reversal_product.item_condition.' . $itemCondition->value
            ) ?? $itemCondition->value;
        }

        $this->moduleTemplate->assignMultiple([
            'reversals' => $this->reversalRepository->findByOrderItem((int) $orderItem->getUid()),
            'reversalStatusOptions' => [
                ReversalType::Cancellation->value => $this->orderStatusRegistry->getLocalizedLabels(ServiceType::Cancellation),
                ReversalType::Return->value => $returnStatusOptions,
            ],
            'newReturnStatusOptions' => $newReturnStatusOptions,
            'itemConditionOptions' => $itemConditionOptions,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function getSearchArgumentsOfModuleData(ModuleData $moduleData): array
    {
        $searchArguments = $moduleData->get('search', []);

        return self::filterSearchArguments(is_array($searchArguments) ? $searchArguments : []);
    }

    /**
     * @param array<array-key, mixed> $searchArguments
     *
     * @return array<string, string>
     */
    private static function filterSearchArguments(array $searchArguments): array
    {
        $filteredSearchArguments = [];

        foreach (self::ALLOWED_SEARCH_ARGUMENTS as $name) {
            $value = $searchArguments[$name] ?? null;
            if (is_scalar($value) && (string) $value !== '') {
                $filteredSearchArguments[$name] = (string) $value;
            }
        }

        return $filteredSearchArguments;
    }

    private function dispatchModifyButtonBarEvent(?Item $orderItem = null): array
    {
        $event = new ModifyButtonBarEvent(
            $this->request,
            $this->settings,
            $this->searchArguments,
            $orderItem
        );

        $this->eventDispatcher->dispatch($event);

        return $event->getButtons();
    }

    private function dispatchModifyModuleTemplateEvent(): void
    {
        $event = new ModifyModuleTemplateEvent(
            $this->request,
            $this->settings,
            $this->moduleTemplate
        );

        $this->eventDispatcher->dispatch($event);
    }

    private function setDocHeader(array $buttons): void
    {
        $buttonBar = $this->moduleTemplate->getDocHeaderComponent()->getButtonBar();

        foreach ($buttons as $button) {
            $title = $this->getLanguageService()->sL(self::LANG_FILE . $button['title']);
            $icon = $this->iconFactory->getIcon($button['icon'], IconSize::SMALL);

            $viewButton = $this->componentFactory->createLinkButton()
                ->setHref($button['link'])
                ->setTitle($title)
                ->setShowLabelText($button['showLabel'])
                ->setIcon($icon)
            ;
            $buttonBar->addButton($viewButton, ButtonBar::BUTTON_POSITION_LEFT, $button['group']);
        }
    }

    private function addListViewButton(): void
    {
        $languageService = $this->getLanguageService();
        $listViewButton = $this->componentFactory->createDropDownButton()
            ->setLabel($languageService->sL(self::LANG_FILE . 'tx_cart.backend.order.list_view'))
            ->setIcon($this->iconFactory->getIcon('actions-cog', IconSize::SMALL))
            ->setShowLabelText(true)
        ;
        foreach ([self::LIST_VIEW_CLASSIC, self::LIST_VIEW_COMPACT] as $listView) {
            $listViewButton->addItem(
                $this->componentFactory->createDropDownRadio()
                    ->setActive($this->listView === $listView)
                    ->setHref($this->uriBuilder->reset()->uriFor('list', ['listView' => $listView]))
                    ->setLabel($languageService->sL(self::LANG_FILE . 'tx_cart.backend.order.list_view.' . $listView))
            );
        }

        $this->moduleTemplate->getDocHeaderComponent()->getButtonBar()->addButton($listViewButton, ButtonBar::BUTTON_POSITION_RIGHT, 0);
    }

    private function addBackendAssets(): void
    {
        $this->pageRenderer->addCssFile('EXT:cart/Resources/Public/Stylesheets/Backend/style.css');

        $this->pageRenderer->loadJavaScriptModule('@extcode/cart/order-module.js');
    }
}
