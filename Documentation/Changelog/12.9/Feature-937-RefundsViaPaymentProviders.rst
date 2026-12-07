.. include:: ../../Includes.rst.txt

=============================================
Feature: #937 - Refunds via payment providers
=============================================

See `Issue 937 <https://github.com/extcode/cart/issues/937>`__

Description
===========

Payment extensions can execute refunds at their payment provider and report
refunds made at the provider (see :ref:`refunds-via-payment-providers`).

Execute a refund at the provider:

*  A payment extension adds itself in the new
   ``\Extcode\Cart\Event\Order\CollectRefundProvidersEvent`` for the orders it
   can refund.
*  The form of a new refund offers "Refund via" the provider; the refund is
   created as ``pending`` and executed. Pending refunds without transaction ID
   have a button "Refund via <provider>".
*  ``\Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundExecutionService``
   dispatches the new ``\Extcode\Cart\Event\Order\ExecuteRefundEvent`` with
   the gross of the refund. The payment extension answers with a
   ``ProviderRefundResult``: refunded or pending with the transaction ID, or
   failed with a reason. A failed refund stays ``pending``. Each execution is
   written to the order history with the new type ``refund_execution``.
*  A refund with a transaction ID is not executed again, and the order is
   locked while the provider is asked, so the money is not paid back twice.

Report a refund made at the provider:

*  ``\Extcode\Cart\Domain\Order\Fulfillment\Refund\ReportedRefundService::report()``
   stores it as ``refunded`` refund with free lines per tax class of the order
   and the transaction ID, or confirms the pending refund with this
   transaction ID. A notification sent twice stores nothing.
*  The paid amount is not checked; the order history notes if the refunds
   exceed it.

Impact
======

Without a payment extension which supports refunds nothing changes. Payment
extensions implement the events and call the service, e.g. cart_paypal.

.. index:: Backend, PHP-API
