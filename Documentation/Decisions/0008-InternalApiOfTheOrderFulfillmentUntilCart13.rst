.. include:: ../Includes.rst.txt

.. _decision-0008:

==========================================================
0008 Internal API of the order fulfillment until cart 13.0
==========================================================

:Status: accepted
:Date: 2026-12-08
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

The order fulfillment is released in cart 12.9 behind the feature toggle
``cart.orderFulfillment`` (see :ref:`decision-0004`). Its classes, methods and
events are new and will change while it is used in the first shops, e.g. the
context of the order changes was bundled in an object of its own before the
release.

cart follows semantic versioning: a public class, method or event does not
change incompatibly in a minor release. How can the API of the fulfillment
still change until it becomes the default?

Decision Drivers
================

* The fulfillment can still be improved in minor releases of cart 12.
* Other extensions know which classes and events they can rely on.
* The status values are stored in the database and must not change.
* The extensions of cart, e.g. cart_pdf and the payment extensions, already
  use the fulfillment.

Considered Options
==================

* Mark the new API as internal until cart 13.0
* Treat the new API as public from cart 12.9 on
* Move the new API to a namespace for experimental code

Decision Outcome
================

Chosen option: "Mark the new API as internal until cart 13.0", because it
keeps the fulfillment open for changes and tells other extensions so with the
annotation which PHP tools already understand.

* All classes added for the fulfillment are annotated with ``@internal``,
  e.g. its services, repositories, events, backend controllers, event
  listeners and view helpers.
* New methods of existing classes are annotated with ``@internal`` as well,
  e.g. ``\Extcode\Cart\Domain\Model\Order\Item::isNetCart()`` and the document
  subject of ``GenerateDocumentEvent`` and ``NumberGeneratorEvent``.
* The status values, e.g. ``PaymentStatus::REFUNDED`` and
  ``ShippingStatus::PARTIALLY_SHIPPED``, are stored in the database and stay
  stable.
* The changelog of cart 12.9 and the documentation of the events point this
  out.
* The extensions of cart follow the changes of the internal API with their
  releases.

Consequences
============

* Good, because the API of the fulfillment can be improved in minor releases
  until cart 13.0.
* Good, because static analysis, e.g. PHPStan, reports the use of the internal
  API in extensions outside of the namespace ``Extcode``.
* Bad, because other extensions which use the fulfillment before cart 13.0
  have to follow its changes, also in minor releases.

Pros and Cons of the Options
============================

Mark the new API as internal until cart 13.0
--------------------------------------------

* Good, because the classes keep their final names and namespaces, so nothing
  is renamed when the API becomes public.
* Bad, because the annotation has to be removed from each class and method
  with cart 13.0.

Treat the new API as public from cart 12.9 on
---------------------------------------------

* Good, because other extensions can rely on the API right away.
* Bad, because every change until cart 13.0 needs a deprecation and a second
  code path.

Move the new API to a namespace for experimental code
-----------------------------------------------------

* Good, because the namespace shows that the code is experimental.
* Bad, because every class has to be moved and renamed when it becomes stable,
  which breaks the extensions which use it.

More Information
================

* `Issue #939 <https://github.com/extcode/cart/issues/939>`__
