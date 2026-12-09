.. include:: ../Includes.rst.txt

.. _decision-0003:

====================================
0003 Order fulfillment stays in cart
====================================

:Status: accepted
:Date: 2026-11-23
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

The fulfillment of an order, i.e. shipments, cancellations, returns and
refunds (see :ref:`decision-0002`), is used by several extensions:

* cart_pdf renders a delivery note per shipment and a credit note per refund.
* The payment extensions execute refunds at the payment provider and report
  refunds made at the payment provider.
* The product extensions, e.g. cart_products, cart_events and cart_books,
  decide which products are shippable, cancelable and returnable, and restock
  canceled and returned products.

Not every shop needs it. Does the fulfillment become part of cart or an
extension of its own?

Decision Drivers
================

* The other extensions should not need optional dependencies and code for an
  installed or a missing fulfillment extension.
* The payment status and the shipping status of the order are derived from
  the operations and changed by the status change service of cart.
* The properties of an ordered product are stored with the order product of
  cart.
* Shops which do not need the fulfillment keep working as before.

Considered Options
==================

* Part of cart
* An extension of its own

Decision Outcome
================

Chosen option: "Part of cart", because the fulfillment changes the status of
the order deep in cart, and every other extension only depends on cart.

The code is in the namespace ``Extcode\Cart\Domain\Order\Fulfillment``, next
to ``Domain\Order\Status`` and ``Domain\Order\History``. The fulfillment is
disabled by default and enabled with the feature toggle
``cart.orderFulfillment``.

Consequences
============

* Good, because the other extensions use the interfaces and events of cart
  without checking if an extension is installed.
* Good, because the derived status of the order uses the status change
  service, the order history and the events of cart.
* Bad, because cart gets bigger, also for shops which do not use the
  fulfillment.
* Bad, because the fulfillment is released with cart and can not get a release
  of its own.

Pros and Cons of the Options
============================

Part of cart
------------

* Good, because the tables, the status values and the events are always
  available, so the other extensions can rely on them.
* Bad, because shops which do not use the fulfillment get its tables and its
  code as well.

An extension of its own
-----------------------

* Good, because cart stays smaller and shops install it only if they need it.
* Good, because it can be released independently of cart.
* Bad, because cart_pdf, the payment extensions and the product extensions
  need an optional dependency and code for both cases.
* Bad, because it has to hook into the status changes, the order history and
  the backend module of cart.
