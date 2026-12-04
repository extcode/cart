.. include:: ../../Includes.rst.txt

===================================================
Feature: #913 - Create shipments for shipped orders
===================================================

See `Issue 913 <https://github.com/extcode/cart/issues/913>`__

Description
===========

The new upgrade wizard "Cart: Create shipments for shipped orders"
(``extcodeCartOrderShipments``) creates one shipment with the status
``shipped`` and all shippable products for every order with the shipping
status ``shipped`` and no shipments (see :doc:`Feature-902-OrderShipments`).
Without it, the shipping status of such an order would be derived as
``partially_shipped`` as soon as a shipment is created for it (see
:doc:`Feature-905-CreateShipmentsAndDeriveShippingStatus`).

The shipped date of the shipment is taken from the latest change of the
shipping status to ``shipped`` in the order history, otherwise it stays empty.
The creation is written to the order history with the initiator
``extcodeCartOrderShipments``. The shipping status of the orders is not
changed and no status mails are sent.

The upgrade wizard is only offered with the feature toggle
``cart.orderFulfillment`` enabled and can be run again, e.g. when the feature
toggle is enabled later.

The feature toggle and the upgrade wizard are documented in
:ref:`shipments`.

Impact
======

Run the upgrade wizard after enabling the feature toggle
``cart.orderFulfillment``. Enabling the feature toggle is meant to be
permanent.

.. index:: Backend, Database
