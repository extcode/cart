.. include:: ../../../Includes.rst.txt

.. _shipments:

==============================
Shipments (partial deliveries)
==============================

An order can be shipped in several shipments. Every shipment has its own
status, carrier, tracking number, tracking URL, shipped date and note, and
contains a count of each shippable product of the order. The shipping status of
the order is derived from the shipments, e.g. ``partially_shipped`` if only
some products are shipped.

The shipments are disabled by default. Enable the feature toggle e.g. in
:file:`config/system/additional.php`:

.. code-block:: php
   :caption: config/system/additional.php

   $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['cart.orderFulfillment'] = true;

With the feature toggle:

*  The order details of the backend module show the shipments of the order and
   a form to create a shipment.
*  The order details show the cancellations and returns of the order and forms
   to cancel products and to create a return. The condition and the restock
   flag of their products can be changed until they are accepted or rejected.
*  The order details show the refunds of the order. A refund is created on a
   page with an overview of the order: everything canceled or returned which
   is not refunded yet is suggested, the counts and lines can be changed
   before the refund is created.
   ``partially_refunded`` and ``refunded`` are derived from the refunds and
   are not offered in the select of the payment status anymore.
*  Each refund which is not ``failed`` has a button to generate its credit
   note, see `Credit notes`_.
*  With a payment extension which supports it, a refund is executed at the
   payment provider, see :ref:`refunds-via-payment-providers`.
*  Choosing ``shipped`` in the select of the shipping status creates one
   shipment with all products which are not in a shipment yet, so shops
   without partial deliveries ship an order as before.
*  ``partially_shipped`` and ``shipped`` are derived from the shipments.
   ``partially_shipped`` is not offered in the select of the shipping status
   anymore, ``shipped`` stays to create a shipment as described above.
*  A shipment which was set to ``shipped`` or ``delivered`` by mistake can be
   changed back, e.g. to ``open``. The editor confirms this correction by
   entering the order number; the shipped date is cleared and the order
   history marks the change as correction. It is refused while products of
   the shipment are in returns which are not rejected. Other extensions pass
   ``isCorrection: true`` to
   ``\Extcode\Cart\Domain\Order\Fulfillment\Shipment\ShipmentStatusChangeService::change()``.
*  An order without shippable products gets the shipping status
   ``not_required``. Products are shippable unless they are virtual products
   in the cart; product extensions may change that, e.g. EXT:cart_products
   with the field "Shippable" of a product. Products of orders placed before
   cart 12.8 are shippable.

Enable the feature toggle once
==============================

Enabling the feature toggle is meant to be permanent. Without the feature
toggle the shipments stay in the database, but they are not shown and the
shipping status is not derived from them anymore. Changes of the shipping
status made in this time do not match the shipments when the feature toggle is
enabled again.

Orders shipped before
=====================

Orders with the shipping status ``shipped`` have no shipments yet. Their
shipping status would be derived as ``partially_shipped`` as soon as a
shipment is created for them. Run the upgrade wizard "Cart: Create shipments
for shipped orders" (``extcodeCartOrderShipments``) after enabling the feature
toggle, e.g. on the command line:

.. code-block:: bash

   vendor/bin/typo3 upgrade:run extcodeCartOrderShipments

The upgrade wizard creates one shipment with the status ``shipped`` and all
shippable products for each such order. The shipped date is taken from the
order history if it knows when the shipping status was changed to ``shipped``,
otherwise it stays empty. The creation is written to the order history with
the initiator ``extcodeCartOrderShipments``.

The upgrade wizard is only offered with the feature toggle enabled. It can be
run again, e.g. after an order was set to ``shipped`` by an extension which
does not create shipments.

Orders with the shipping status ``open``, ``on_hold`` or ``in_process`` need
no shipments, nothing is shipped there.

Refunds
=======

A refund pays back a part of an order, e.g. returned products with their share
of the coupons. Its lines are suggested from the canceled and returned counts:

*  The value of the counts and the share of each coupon. A percentage coupon is
   shared per tax class, other coupons in their own tax class, like on the
   invoice. The refund of the last counts gets the remainder, so the refunds of
   an order add up to its amounts exactly.
*  The shipping and payment costs only when all shippable products are
   canceled or returned. After a complete withdrawal the outbound shipping
   costs are refunded up to the cheapest standard delivery (§ 357 BGB); after a
   partial withdrawal they are not refunded.

A refund is checked before it is stored: the refunded counts must be canceled
or returned, the product lines must not exceed the value of the ordered
products and all refunds must not exceed the paid amount. An editor may
override the first two checks with a reason, which is written to the order
history; the paid amount can not be exceeded. When a refund is refunded, the
payment status of a paid order becomes ``partially_refunded`` or
``refunded``; an order which was never paid keeps its payment status.

The refunds are configured with the site set ``extcode/cart-fulfillment``. Add
it to the dependencies of the site of the storage page of the orders, without
it the defaults apply:

``extcode.cart.refund.unpaidOrders``
    Allows refunds and credit notes for orders which are not paid (default
    ``false``). Otherwise a cancellation only reduces the amount to pay.

``extcode.cart.refund.shippingAmount``
    The highest gross shipping costs suggested for a refund, e.g. those of the
    cheapest standard delivery for shops with express delivery. Empty (default)
    suggests the full shipping costs.

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cart:
       refund:
         unpaidOrders: false
         shippingAmount: '4.95'

Credit notes
============

A credit note is the accounting document of a refund, it corrects the invoice.
The button "Generate credit note" of a refund generates its number and its
PDF:

*  The number is counted per cart page in the registry key
   ``lastCreditNote_<cart pid>``, like the invoice numbers. Once a refund has a
   number, it keeps it; generating the credit note again only adds a new PDF.
   A number entered by hand when creating the refund is kept, the refund only
   gets the date of the credit note.
*  The PDF is generated by a document extension like cart_pdf, which attaches
   it to the refund. Without one only the number is generated.
*  Failed refunds get no credit note. The order needs an invoice number,
   because the credit note references the invoice.

Each generation is written to the order history.

.. _refunds-via-payment-providers:

Refunds via payment providers
=============================

A payment extension which supports refunds, e.g. cart_paypal, pays back the
money at the payment provider. The form of a new refund offers "Refund via"
the provider of the order: the refund is created as ``pending`` and executed
at the provider with the gross of the refund, also if it contains negative
lines like return costs. A pending refund without transaction ID has a button
to execute it as well.

*  If the provider refunds it, the refund gets the ID of the provider as
   transaction ID and becomes ``refunded``.
*  If the provider accepts it but pays back later, the refund stays
   ``pending`` with the transaction ID until the provider confirms it.
*  If the provider refuses it, the refund stays ``pending`` with the reason in
   the order history, so it can be executed again or changed by hand.

A refund with a transaction ID is not executed again, so the money is not paid
back twice.

Refunds made at the provider, e.g. in its dashboard, are reported by the
payment extension, e.g. via a webhook, and stored as ``refunded`` refund with
free lines and the transaction ID. The amount is split into one line per tax
class of the order, weighted by the gross of the products, shipping and
payment in the tax class. A notification sent twice stores the refund once; a
pending refund executed from the backend is confirmed. The paid amount is not
checked, as the money is paid back already; the order history notes if the
refunds exceed it.

Payment extensions report such a refund with
``\Extcode\Cart\Domain\Order\Fulfillment\Refund\ReportedRefundService::report()``:

.. code-block:: php

   $result = $this->reportedRefundService->report(
       orderItemUid: $orderItemUid,
       gross: 20.00,
       transactionId: $payPalRefundId,
       title: 'Refund in the PayPal dashboard',
       context: $this->orderChangeContextFactory->withSource(OrderChangeSource::Api, 'cart_paypal'),
   );
