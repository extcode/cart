.. include:: ../../Includes.rst.txt

.. _developer-events:

======
Events
======

The extcode/cart extension uses events in some places, especially to
integrate custom requirements in the ordering process.

.. important::

   The events of the order fulfillment (shipments, cancellations, returns and
   refunds) and the document subject of `GenerateDocumentEvent` and
   `NumberGeneratorEvent` are marked as internal until cart 13.0. They may
   change in a minor release while the order fulfillment is behind the
   feature toggle `cart.orderFulfillment`.

You can register your own EventListener for the following
events:

.. confval:: \Extcode\Cart\Event\Cart\BeforeShowCartEvent

   Triggered before the cart is shown.

   Allows adaptions of the cart object itself in `CartController` and
   `CartPreviewController`. In the `CartController` the orderItem can changed too.
   This event do not save the changes to the session.

.. confval:: \Extcode\Cart\Event\Cart\UpdateCountryEvent

   This event is triggered when the user changes the country in the order
   form.

.. confval:: \Extcode\Cart\Event\Cart\UpdateCurrencyEvent

   This event is triggered when the user changes the currency in the order
   form.

.. confval:: \Extcode\Cart\Event\Form\AddToCartFinisherEvent

   This event is triggered in `AddToCartFinisher` for form based products.

.. confval:: \Extcode\Cart\Event\Mail\AttachmentEvent

   Allows you to define file paths as attachments for mails send to buyer or
   seller.

.. confval:: \Extcode\Cart\Event\CheckProductAvailabilityEvent

   This event is triggered when it is necessary to check whether a product
   is still available in sufficient quantity in the warehouse.

   The product extensions should implement an EventListener that checks the
   products of this extension.

   If a product is no longer available or not available
   in sufficient quantity, the property `$available` must be set to `false`.

   In addition, the EventListener can pass messages.

   If there is no availability check in the product extension, no
   EventListener needs to be implemented.

.. confval:: \Extcode\Cart\Event\ProcessOrderCheckStockEvent

   The event is triggered in the
   `\Extcode\Cart\Controller\Cart\OrderController::createAction`
   and allows to cancel the further ordering process if the number of
   products in the shopping cart is no longer available in the meantime.

.. confval:: \Extcode\Cart\Event\RetrieveProductsFromRequestEvent

   This event is triggered when an "addToCart" form is submitted.

   The extension passes the form data in this event.

   Each product extension must provide an EventListener for its own product
   type that returns one or more products based on this form data.

   It is up to the product extension how to create these products as instances
   of the class `\Extcode\Cart\Domain\Model\Cart\Product`.

   Products can be loaded from the database, but also created based on the
   form data, or fetched from another system via an API.

.. confval:: \Extcode\Cart\Event\Order\CreateEvent

   This event is used by the extension itself, but can be extended by
   custom EventListeners.

   It is the first event that is called when the order is submitted.
   This event implements the StoppableEventInterface.

.. confval:: \Extcode\Cart\Event\Order\PersistOrderEvent

   This event is triggered by an EventListener which listens to
   `\Extcode\Cart\Event\Order\CreateEvent` (the one here above) so its quite
   at the beginning of the creation of an order.

   This event is used of the extension itself to store the order with all
   needed information (addresses, products, tax classes, usage of coupons,
   payment, shipping and other data related to an order).

.. confval:: \Extcode\Cart\Event\Order\BeforePersistOrderProductEvent

   This event is triggered by the EventListener which stores the products of
   the order (`PersistOrderEvent`), once per ordered product or backend
   variant before it is stored.

   Product extensions can decide whether the ordered product is shippable,
   cancelable and returnable with `setShippable()`, `setCancelable()` and
   `setReturnable()`. The event provides the order, the ordered product, the
   product of the cart and, for backend variants, the variant.

   By default an ordered product is shippable unless the product of the cart
   is a virtual product, and it is cancelable and returnable.

   The values are a snapshot at order time and are not changed afterwards.
   Rules depending on the time, e.g. a ticket can be canceled until 14 days
   before the event, do not belong here.

   ..  code-block:: php
       :caption: EXT:my_extension/Classes/EventListener/Order/OrderProductProperties.php

       <?php

       declare(strict_types=1);

       namespace MyVendor\MyExtension\EventListener\Order;

       use Extcode\Cart\Event\Order\BeforePersistOrderProductEvent;
       use TYPO3\CMS\Core\Attribute\AsEventListener;

       #[AsEventListener('my-extension--order--order-product-properties')]
       final readonly class OrderProductProperties
       {
           public function __invoke(BeforePersistOrderProductEvent $event): void
           {
               if ($event->getCartProduct()->getProductType() !== 'MyProductType') {
                   return;
               }

               // e.g. personalized products
               $event->setCancelable(false);
               $event->setReturnable(false);
           }
       }

.. confval:: \Extcode\Cart\Event\Order\NumberGeneratorEvent

   It is the second event that is called when the order is submitted.

   This event is used by the extension itself, but can be extended by
   custom EventListeners. The EventListeners that the cart extension
   itself registers to this event can very easily be replaced with
   custom EventListeners.

   The event is also triggered in the backend if an invoice or delivery
   number is subsequently generated there, because they should not be
   generated automatically during the ordering process.

   A Payment provider extensions can also trigger this event if the
   payment process was successful and an invoice is to be sent instead
   of an order confirmation.

.. confval:: \Extcode\Cart\Event\Order\StockEvent

   The third event should again be used by product extensions if they
   provide stock management.

   The EventListener should perform stock management for products of this
   extension. Either count down the stock counter in the database or tell
   the product service via an interface which products were bought how often.

.. confval:: \Extcode\Cart\Event\Order\PaymentEvent

   This fourth event in the row can be implemented by payment provider
   extensions to forward to the payment provider at this point.

   In case of forwarding, the processing of the following events should be
   prevented via the `StoppableEventInterface`, because
   `\Extcode\Cart\Event\Order\FinishEvent` is only necessary if the
   payment process is successful.

   If the payment process is successful, the payment provider extension
   should trigger the event `\Extcode\Cart\Event\Order\FinishEvent`.

.. confval:: \Extcode\Cart\Event\Order\FinishEvent

   The fifth and final event in the ordering process is to finish the order.

   This is mainly used by the cart extension itself to finalize the order
   process.

   Here, among other things, emails are sent. Other extensions can
   use this event to generate PDF documents, register users or assign
   registered users to another user group.

.. confval:: \Extcode\Cart\Event\Order\BeforeStatusChangeEvent

   This event is triggered by the `StatusChangeService` before the payment or
   the shipping status of an order is changed. Listeners can prevent the
   change with `veto()`. See :ref:`developer-order-status-events`.

.. confval:: \Extcode\Cart\Event\Order\AfterStatusChangeEvent

   This event is triggered by the `StatusChangeService` after the payment or
   the shipping status of an order was changed and written to the order
   history, e.g. to send an email. See :ref:`developer-order-status-events`.

.. confval:: \Extcode\Cart\Event\Order\BeforeShipmentStatusChangeEvent

   This event is triggered by the `ShipmentStatusChangeService` before the
   status of a shipment is changed. Listeners can prevent the change with
   `veto()`.

.. confval:: \Extcode\Cart\Event\Order\AfterShipmentStatusChangeEvent

   This event is triggered by the `ShipmentStatusChangeService` after the
   status of a shipment was changed and written to the order history, before
   the shipping status of the order is derived from its shipments.

.. confval:: \Extcode\Cart\Event\Order\BeforeReversalCreationEvent

   This event is triggered by the `ReversalCreationService` before a
   cancellation or a return is created. Listeners can prevent the creation
   with `veto()`; an editor in the backend may override a veto with a reason.
   EXT:cart vetoes products which are not cancelable or not returnable with
   the listener `cart--order--fulfillment--veto-not-cancelable-or-not-returnable-products`.

.. confval:: \Extcode\Cart\Event\Order\AfterReversalCreationEvent

   This event is triggered by the `ReversalCreationService` after a
   cancellation or a return was created and written to the order history.

.. confval:: \Extcode\Cart\Event\Order\BeforeReversalStatusChangeEvent

   This event is triggered by the `ReversalStatusChangeService` before the
   status of a cancellation or a return is changed. Listeners can prevent the
   change with `veto()`.

.. confval:: \Extcode\Cart\Event\Order\AfterReversalStatusChangeEvent

   This event is triggered by the `ReversalStatusChangeService` after the
   status of a cancellation or a return was changed and written to the order
   history, before the shipping status of the order is derived.

.. confval:: \Extcode\Cart\Event\Order\RestockOrderProductsEvent

   This event is triggered once when a cancellation or a return becomes
   accepted, with its products which are restocked. Product extensions put
   the products of their product type back into stock and report problems
   with `addError()`.

.. confval:: \Extcode\Cart\Event\Order\BeforeRefundCreationEvent

   This event is triggered by the `RefundCreationService` before a refund is
   created, with the amounts of the order and of its refunds. Listeners can
   prevent the creation with `veto()`; an editor in the backend may override a
   veto with a reason.

.. confval:: \Extcode\Cart\Event\Order\AfterRefundCreationEvent

   This event is triggered by the `RefundCreationService` after a refund was
   created and written to the order history, before the payment status of the
   order is derived.

.. confval:: \Extcode\Cart\Event\Order\BeforeRefundStatusChangeEvent

   This event is triggered by the `RefundStatusChangeService` before the
   status of a refund is changed. Listeners can prevent the change with
   `veto()`.

.. confval:: \Extcode\Cart\Event\Order\AfterRefundStatusChangeEvent

   This event is triggered by the `RefundStatusChangeService` after the status
   of a refund was changed and written to the order history, before the
   payment status of the order is derived.

.. confval:: \Extcode\Cart\Event\Order\CollectRefundProvidersEvent

   This event is triggered in the backend to ask which payment extensions can
   refund the order at their provider. A payment extension adds itself with
   `addRefundProvider()`, e.g. `addRefundProvider('paypal', 'PayPal')` for an
   order paid with PayPal. The backend then offers to execute refunds via
   this provider, see :ref:`refunds-via-payment-providers`.

.. confval:: \Extcode\Cart\Event\Order\ExecuteRefundEvent

   This event is triggered by the `RefundExecutionService` to execute a
   pending refund at the payment provider. The listener of the provider
   (`getRefundProvider()`) pays back `getAmount()`, the gross of the refund,
   via the API of the provider and sets the answer with `setResult()`:
   `ProviderRefundResult::refunded()` or `pending()` with the id of the refund
   at the provider, or `failed()` with the reason. The first result stops the
   propagation. Errors of the API are caught by the listener and reported as
   `failed()`.

.. confval:: `Extcode\Cart\Event\Order\UpdateServiceEvent

   This event is triggered when the payment or shipping status of an order is
   changed in the backend.

.. confval:: \Extcode\Cart\Event\Order\ExportEvent

   This event is triggered in the `exportAction` of the backend module
   `OrderController`. It passes the request with the requested format,
   the settings and the search arguments of the order list.

   An EventListener checks whether it is responsible for the requested format
   (`getFormat()`) and sets the response with the exported orders
   (`setResponse()`). The first response set stops the propagation of the
   event.

   The extension itself registers the EventListener
   `\Extcode\Cart\EventListener\Order\Export\FluidTemplate` with the
   identifier `cart--order--export--fluid-template`. It is responsible for
   every format for which the template `Backend/Order/Order/Export.<format>`
   exists in the template root paths of the backend module, e.g. the
   `Export.csv` of the extension.

   See :ref:`replace-order-export` how to replace this EventListener.

.. confval:: `Extcode\Cart\Event\Session\AfterRestoreAddressEvent`

   This event is triggered in the `SessionHandler` and can be used to validate
   or change the address after restoring the data them from the session.

.. confval:: `Extcode\Cart\Event\Session\AfterRestoreCartEvent`

   This event is triggered in the `SessionHandler` and can be used to validate
   or change the cart after restoring the data from the session.

.. confval:: `Extcode\Cart\Event\Session\BeforeWriteAddressEvent`

   This event is triggered in the `SessionHandler` and can be used to change
   the address before writing the data to the session.

.. confval:: `Extcode\Cart\Event\Session\BeforeWriteCartEvent`

   This event is triggered in the `SessionHandler` and can be used to validate
   or change the cart before writing the data to the session.



.. confval:: \Extcode\Cart\Event\Template\Components\ModifyButtonBarEvent

   This event is triggered in the `listAction` and `showAction` of the backend
   module `OrderController`.

   The event allows to add own buttons or change existing buttons in the
   DocHeader of the module template.

.. confval:: \Extcode\Cart\Event\Template\Components\ModifyModuleTemplateEvent

   This event is triggered in the `listAction` and `showAction` of the backend
   module `OrderController`.

   The event allows to assign own data to the module template.

.. confval:: \Extcode\Cart\Event\View\ModifyViewEvent

   This event is triggered in the several actions of the frontend plugins.

   The event allows to assign own data to the view.

.. _replace-order-export:

Replace the order export
========================

The EventListener `cart--order--export--fluid-template` renders the export
with Fluid and the Extbase domain models. For a large number of orders it can
be faster to fetch the data directly from the database and to generate the
file with PHP.

Register an own EventListener before the one of the extension
--------------------------------------------------------------

This is the recommended way. The own EventListener is called first. As soon
as it sets a response, the propagation of the event is stopped and the
EventListener of the extension is not called anymore. For all other formats
the EventListener of the extension is still used.

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/Order/Export/Csv.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyExtension\EventListener\Order\Export;

    use Extcode\Cart\Event\Order\ExportEvent;
    use Psr\Http\Message\ResponseFactoryInterface;
    use Psr\Http\Message\StreamFactoryInterface;

    final readonly class Csv
    {
        public function __construct(
            private ResponseFactoryInterface $responseFactory,
            private StreamFactoryInterface $streamFactory,
        ) {}

        public function __invoke(ExportEvent $event): void
        {
            if ($event->getFormat() !== 'csv') {
                return;
            }

            // fetch the orders with the QueryBuilder, respect
            // $event->getSearchArguments() and write them with fputcsv()
            $csv = '...';

            $event->setResponse(
                $this->responseFactory->createResponse()
                    ->withHeader('Content-Type', 'text/csv; charset=utf-8')
                    ->withHeader('Content-Disposition', 'attachment; filename="orders.csv"')
                    ->withBody($this->streamFactory->createStream($csv))
            );
        }
    }

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      MyVendor\MyExtension\EventListener\Order\Export\Csv:
        tags:
          - name: event.listener
            identifier: 'my-extension--order--export--csv'
            before: 'cart--order--export--fluid-template'

Replace the EventListener of the extension
------------------------------------------

Alternatively the service definition of the EventListener of the extension
can be overwritten with the same identifier. The EventListener of the
extension is not called anymore, for no format at all. The own EventListener
has to handle every format offered in the backend module.

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      MyVendor\MyExtension\EventListener\Order\Export\Csv:
        tags:
          - name: event.listener
            identifier: 'cart--order--export--fluid-template'

The extension providing this service definition has to be loaded after the
cart extension, e.g. by requiring `extcode/cart` in its `composer.json`.
