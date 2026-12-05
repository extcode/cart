.. include:: ../../Includes.rst.txt

============================================================
Feature: #931 - Create refunds and derive the payment status
============================================================

See `Issue 931 <https://github.com/extcode/cart/issues/931>`__

Description
===========

Refunds (see :doc:`Feature-929-OrderRefunds`) are created and changed by
services in ``\Extcode\Cart\Domain\Order\Fulfillment\Refund``:

``RefundCreationService::create()``
   Checks the refund with the order locked: the lines belong to the order, the
   refunded counts of an ordered product are canceled or returned, its product
   lines do not exceed its value, and all refunds which did not fail do not
   exceed the paid amount (the total of a paid order). A listener of the
   ``BeforeRefundCreationEvent`` may veto. From the backend, an override
   reason overrides a veto and the checks of the counts and the amounts; the
   paid amount can not be exceeded. The result tells why a refund was not
   created (``RefundCreationOutcome``).

``RefundSuggestion::suggestForReversal()`` and ``suggestForCounts()``
   Suggest the lines: the value of the counts, the share of each coupon (per
   tax class for percentage coupons, otherwise in the tax class of the
   coupon), and the shipping and payment costs when all shippable products are
   canceled or returned. The refund of the last counts gets the remainder of
   the rounded shares.

``RefundStatusChangeService::change()``
   Changes the status (``pending`` → ``refunded`` or ``failed``, both final)
   like the status of shipments and reversals.

When a refund is refunded, the payment status of a paid order is derived:
``partially_refunded`` or ``refunded``. It is changed like a change of an
editor, with order history, status events and status mails. An order which
was never paid keeps its payment status.

The new site set ``extcode/cart-fulfillment`` has the settings
``extcode.cart.refund.unpaidOrders`` (refunds for unpaid orders, default off)
and ``extcode.cart.refund.shippingAmount`` (the highest suggested shipping
costs, empty for the full costs).

New events: ``BeforeRefundCreationEvent``, ``AfterRefundCreationEvent``,
``BeforeRefundStatusChangeEvent`` and ``AfterRefundStatusChangeEvent``.

Impact
======

The database schema has to be updated, the refund table gets the column
``override_reason``. EXT:cart uses the services only with the feature toggle
``cart.orderFulfillment`` enabled, the backend view follows separately.

.. index:: Database, PHP-API
