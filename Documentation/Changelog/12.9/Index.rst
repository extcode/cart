.. include:: ../../Includes.rst.txt

12.9 Changes
============

**Table of contents**

.. contents::
   :local:
   :depth: 1

.. important::

   The classes, methods and events of the order fulfillment are marked as
   internal until cart 13.0. They may change in a minor release while the
   order fulfillment is behind the feature toggle `cart.orderFulfillment`.

12.9.0
------

Features
~~~~~~~~

*  :doc:`#902 - Shipments with lines <Feature-902-OrderShipments>`
*  :doc:`#905 - Create shipments and derive the shipping status <Feature-905-CreateShipmentsAndDeriveShippingStatus>`
*  :doc:`#907 - Show and create shipments in the backend order view <Feature-907-ShipmentsInTheBackendOrderView>`
*  :doc:`#913 - Create shipments for shipped orders <Feature-913-CreateShipmentsForShippedOrders>`
*  :doc:`#916 - Cancellations and returns with lines <Feature-916-OrderCancellationsAndReturns>`
*  :doc:`#918 - Create cancellations and returns and change their status <Feature-918-CreateCancellationsAndReturns>`
*  :doc:`#920 - Restock products of accepted cancellations and returns <Feature-920-RestockProductsOfAcceptedCancellationsAndReturns>`
*  :doc:`#922 - Show and create cancellations and returns in the backend order view <Feature-922-CancellationsAndReturnsInTheBackendOrderView>`
*  :doc:`#926 - Compact view of the order list <Feature-926-CompactViewOfTheOrderList>`
*  :doc:`#929 - Refunds with lines <Feature-929-OrderRefunds>`
*  :doc:`#931 - Create refunds and derive the payment status <Feature-931-CreateRefundsAndDeriveThePaymentStatus>`
*  :doc:`#933 - Show and create refunds in the backend order view <Feature-933-RefundsInTheBackendOrderView>`
*  :doc:`#935 - Generate credit notes for refunds <Feature-935-CreditNotesForRefunds>`
*  :doc:`#937 - Refunds via payment providers <Feature-937-RefundsViaPaymentProviders>`

Deprecations
~~~~~~~~~~~~

*  :doc:`#926 - Classic view of the order list as default <Deprecation-926-ClassicViewOfTheOrderList>`

Bugfixes
~~~~~~~~

*  Add a backend variant to a backend variant without warning (`#921 <https://github.com/extcode/cart/pull/921>`__)
*  Confirm reverting a shipped shipment (`#924 <https://github.com/extcode/cart/issues/924>`__)
*  Status colors of the order list in dark mode (`#926 <https://github.com/extcode/cart/issues/926>`__)

.. toctree::
   :hidden:
   :glob:

   *-*
