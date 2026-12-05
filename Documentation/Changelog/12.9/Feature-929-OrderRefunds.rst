.. include:: ../../Includes.rst.txt

==================================
Feature: #929 - Refunds with lines
==================================

See `Issue 929 <https://github.com/extcode/cart/issues/929>`__

Description
===========

A refund pays back a part of an order, e.g. a returned product with its share
of a coupon. This change adds the data model, like
:doc:`Feature-902-OrderShipments` and
:doc:`Feature-916-OrderCancellationsAndReturns` did. Creating refunds, the
suggested amounts, deriving the payment status, the backend UI and the credit
note follow separately.

*  ``tx_cart_domain_model_order_refund``: order item, optional cancellation or
   return, status, gross and net (the sums of the lines), transaction id of
   the payment provider, credit note number and date, and a note.
*  ``tx_cart_domain_model_order_refund_line``: the lines of a refund with
   type, ordered product, order discount, count, title, gross, net, tax and
   tax class. Each line has one tax class; the share of a coupon which applies
   to several tax classes becomes one line per tax class, like on the
   invoice. The types are:

   ``product``
      A count of an ordered product, or count 0 with an amount for a price
      reduction, e.g. because of a defect.
   ``discount``
      The share of a coupon in one tax class, negative.
   ``shipping``, ``payment``
      The costs of shipping and payment.
   ``free``
      Any amount, e.g. goodwill, or negative for return costs; also a refund
      reported by the payment provider without details.

Refunds are no Extbase models. The readonly objects
``\Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund`` and
``\Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine`` are read and stored by
``\Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository``. The type is the
enum ``\Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType``. The TCA of both
tables is read only, the refunds are shown in the order item record.

New status (see :ref:`developer-order-status`):

*  The new type ``refund`` with the status ``pending``, ``refunded`` and
   ``failed`` (``\Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus``).
*  The payment status ``partially_refunded`` and ``refunded`` between ``paid``
   and ``canceled``. ``canceled`` stays for orders which were never paid.

The order history knows the type ``refund_status``.

Impact
======

The database schema has to be updated. Nothing changes for existing orders.

The select of the payment status in the backend module offers the new status
``partially_refunded`` and ``refunded``. An extension which registers these
identifiers already keeps its label and its position, because the status of
the extensions are loaded after the ones of EXT:cart.

``\Extcode\Cart\Domain\Order\Status\ServiceType`` has the new case ``Refund``.
Code that matches all cases of the enum has to handle it.

.. index:: Backend, Database, PHP-API
