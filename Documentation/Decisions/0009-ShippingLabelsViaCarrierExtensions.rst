.. include:: ../Includes.rst.txt

.. _decision-0009:

===========================================
0009 Shipping labels via carrier extensions
===========================================

:Status: accepted
:Date: 2026-12-10
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

A shipment of the order fulfillment (see :ref:`decision-0002`) needs a
shipping label of the carrier, often a return label as well. Without an
integration, editors create them in the portal of the carrier and copy the
tracking number into the shipment by hand.

Each carrier has its own API: its own authentication, its own products and
services, its own label formats and its own rules for canceling a label. Most
shops send with one or two carriers. The shop knows neither the weight nor the
size of its products.

How does cart create shipping labels?

Decision Drivers
================

* A shop installs only the carriers it sends with.
* A change of a carrier API does not need a release of cart.
* cart does not depend on the libraries of the carriers.
* The access data of a carrier differ per site, e.g. per country or brand.
* The parcel sent to the carrier needs a weight and dimensions, which the
  products do not have.

Considered Options
==================

* An interface in cart, one extension per carrier
* All carriers in cart
* One extension for a shipping service which connects many carriers

Decision Outcome
================

Chosen option: "An interface in cart, one extension per carrier", because
cart keeps the shipping labels, the backend forms and the order history in
one place, while each carrier is installed and released on its own, e.g.
cart_dhl and cart_hermes.

* A carrier extension implements
  ``\Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierInterface``,
  autoconfigured services implementing it are registered with the tag
  ``cart.shipping_label.carrier``.
* The access data are site settings of the carrier extension, read from the
  site of the order.
* The editor maintains parcel options in the folder of the orders: carrier,
  product, services, weight and dimensions, and price, tracking and coverage
  for the suggestion. For a shipment, the cheapest option which covers the
  value of the shipped products and includes tracking is recommended.
* cart stores the labels and their documents, fills the tracking of the
  shipment and writes every created, canceled or voided label to the order
  history. A label which the carrier API can not cancel is only marked as
  void.
* Labels belong to the operations of the order fulfillment, not to the
  order: a shipping label to a shipment, so a partial delivery gets one label
  per shipment, and a return label optionally to a return.
* A label stores a list of the documents of the carrier as they are, cart
  converts none of them. Each document has a type, e.g. label, QR code,
  customs declaration or cash on delivery, because they are used
  differently: the label is printed, with the QR code a customer hands in a
  parcel without a printed label, an email to the customer may attach the
  one and show the other inline and leave out the customs documents. Sending
  documents to the customer is not part of this decision, but they are
  stored from the start, so labels created before do not lack them.

Consequences
============

* Good, because a shop installs only the carriers it needs, and a carrier
  extension follows its API without a release of cart.
* Good, because the backend forms, the suggestion of the parcel options and
  the order history are the same for every carrier.
* Bad, because the interface is part of the API of cart, every change of it
  affects all carrier extensions. It is internal until cart 13.0 (see
  :ref:`decision-0008`).
* Bad, because the editor maintains the parcel options by hand, the weight of
  a parcel is not calculated from its products.

Pros and Cons of the Options
============================

An interface in cart, one extension per carrier
-----------------------------------------------

* Good, because each carrier extension uses the API of its carrier directly,
  with all its products and services.
* Bad, because every carrier needs an extension of its own.

All carriers in cart
--------------------

* Good, because there is only one extension to install.
* Bad, because every change of a carrier API needs a release of cart.
* Bad, because every shop gets the code of all carriers.

One extension for a shipping service which connects many carriers
-----------------------------------------------------------------

* Good, because one integration covers many carriers.
* Bad, because the shop needs a contract with the shipping service in
  addition to the contracts with the carriers.
* Bad, because it only offers the products and services which the shipping
  service supports.

More Information
================

* :ref:`developer-shipping-labels`
* `Issue #949 <https://github.com/extcode/cart/issues/949>`__
