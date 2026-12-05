.. include:: ../../Includes.rst.txt

====================================================
Feature: #916 - Cancellations and returns with lines
====================================================

See `Issue 916 <https://github.com/extcode/cart/issues/916>`__

Description
===========

Ordered products can be canceled before they are shipped and returned after
they are shipped, both for a part of the ordered count. This change adds the
data model, like :doc:`Feature-902-OrderShipments` did for shipments.
Creating cancellations and returns, the quantities, deriving the shipping
status, restocking and the backend UI follow separately.

*  ``tx_cart_domain_model_order_reversal``: order item, type (``cancellation``
   or ``return``), status, reason, return number, received date, the reason
   why a product was canceled or returned although it is not cancelable or
   not returnable, and a note.
*  ``tx_cart_domain_model_order_reversal_product``: the products of a
   cancellation or return, the count of an ordered product, whether it is
   restocked and its condition (``new``, ``used`` or ``damaged``).

Cancellations and returns are stored in one table, because they share their
fields and their products. Both reverse a part of the order on the side of
the goods, so they are called reversals in the code, while refunds pay money
back. They are no Extbase models. The readonly objects
``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\Reversal`` and
``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalProduct`` are read and
stored by ``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalRepository``.
The type is the enum ``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReversalType``,
the condition the enum ``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\ItemCondition``.
The TCA of both tables is read only, the cancellations and returns are shown
in the order item record.

New status (see :ref:`developer-order-status`):

*  The new type ``cancellation`` with the status ``requested``, ``accepted``
   and ``rejected`` (``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\CancellationStatus``).
*  The new type ``return`` with the status ``requested``, ``received``,
   ``accepted`` and ``rejected`` (``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\ReturnStatus``).
*  The shipping status ``canceled`` (all ordered products are canceled).

Impact
======

The database schema has to be updated. Nothing changes for existing orders.

The select of the shipping status in the backend module offers the new status
``canceled``. Own shipping status which are registered after ``shipped`` are
listed after ``canceled`` now.

``\Extcode\Cart\Domain\Order\Status\ServiceType`` has the new cases
``Cancellation`` and ``Return``. Code that matches all cases of the enum has to
handle them.

.. index:: Backend, Database, PHP-API
