.. include:: ../Includes.rst.txt

.. _decision-0004:

=============================================
0004 Feature toggle for the order fulfillment
=============================================

:Status: accepted
:Date: 2026-11-23
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

The order fulfillment (see :ref:`decision-0002` and :ref:`decision-0003`) is
developed step by step and released in minor releases of cart 12. It changes
the backend module and derives the payment status and the shipping status of
an order from the operations. A shop which updates to a minor release must
keep working as before.

How is the order fulfillment released before it is complete and before every
shop wants it?

Decision Drivers
================

* A minor release does not change the behaviour of an existing shop.
* Shops and other extensions can use the fulfillment before cart 13.0.
* The other extensions, e.g. cart_pdf, the payment extensions and the product
  extensions, can rely on the database schema and the events of cart.

Considered Options
==================

* A feature toggle
* Release the order fulfillment with cart 13.0 only
* Enable the order fulfillment for every shop in a minor release

Decision Outcome
================

Chosen option: "A feature toggle", because the fulfillment is released early
without changing existing shops, like other features of cart before, e.g.
``cart.useNewOrderMailSender``.

* The feature toggle is ``cart.orderFulfillment`` and disabled by default.
* Always active: the database schema and the TCA, the properties of the
  ordered products, the status values of the registry, the interfaces and the
  events, and bugfixes.
* Only with the feature toggle: the backend forms of the operations, their
  services, the derived status of the order and the shipment created when an
  order is set to ``shipped``.
* Enabling the feature toggle is one-way: once operations exist, the status of
  the order is derived from them. Disabling it again lets the status of the
  order and the operations drift apart. The documentation points this out.

Consequences
============

* Good, because the fulfillment is used in real shops before it becomes the
  default.
* Good, because the other extensions write the properties of the ordered
  products and listen to the events whether the toggle is enabled or not.
* Bad, because cart has two code paths until the fulfillment becomes the
  default.
* Bad, because the toggle can be enabled long after the update of cart, so
  the upgrade wizard for existing orders has to be repeatable.

Pros and Cons of the Options
============================

A feature toggle
----------------

* Good, because each shop decides when to start with the fulfillment.
* Bad, because disabling it again is not supported.

Release the order fulfillment with cart 13.0 only
-------------------------------------------------

* Good, because there is only one code path.
* Bad, because the fulfillment is developed apart from the released code and
  used by shops only after the major release.

Enable the order fulfillment for every shop in a minor release
--------------------------------------------------------------

* Good, because there is only one code path.
* Bad, because the status of existing orders and the backend change with a
  minor release, which breaks the expectations of a minor release.

More Information
================

* :ref:`shipments`
