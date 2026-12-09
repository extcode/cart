.. include:: ../Includes.rst.txt

.. _decision-0005:

======================================================
0005 Readonly domain objects instead of Extbase models
======================================================

:Status: accepted
:Date: 2026-11-24
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

The operations of the order fulfillment (see :ref:`decision-0002`), i.e.
shipments, cancellations, returns, refunds and their lines, are stored in
tables of their own. The order of cart, its products and its services are
Extbase models.

A shipment must never contain more than is ordered, even if two editors ship
the same order at the same time. The counts are checked and the operation is
written in one database transaction, and the status of the order is derived
from the operations afterwards.

How are the operations represented and stored?

Decision Drivers
================

* Checking the counts and writing an operation happen in one database
  transaction, under a lock of the order.
* An operation is written completely or not at all, together with its entry
  in the order history.
* Integrators and other extensions read the operations, but change them only
  through the services of cart, which check the counts, dispatch the events
  and write the order history.

Considered Options
==================

* Readonly domain objects and DBAL repositories
* Extbase models and repositories

Decision Outcome
================

Chosen option: "Readonly domain objects and DBAL repositories", like the
entries of the order history (``Extcode\Cart\Domain\Order\History\OrderChange``),
because the transaction and the lock are in the hands of the services and not
of the persistence of Extbase.

* The operations and their lines are ``final readonly`` classes in
  ``Extcode\Cart\Domain\Order\Fulfillment``. A change creates a new object.
* Their repositories use the database connection of TYPO3 (Doctrine DBAL) and
  are only written by the services of the fulfillment, in a database
  transaction.
* The Extbase model of the order gets no relation to the operations, e.g. no
  ``getShipments()``. Controllers and services pass the operations to views,
  emails and documents.

Consequences
============

* Good, because the check of the counts and the write of an operation are
  atomic, also for concurrent requests.
* Good, because an operation can not be changed by accident, e.g. by an
  integrator who passes a changed object to an Extbase repository.
* Bad, because the operations are not available as properties of the order
  in Fluid templates, e.g. ``{orderItem.shipments}``, but have to be passed
  to the view.
* Bad, because the repositories map the rows to objects and back by hand.

Pros and Cons of the Options
============================

Readonly domain objects and DBAL repositories
---------------------------------------------

* Good, because the services decide when an operation is written and in which
  transaction.
* Good, because readonly objects can be passed to events and views without
  being changed there.
* Bad, because the mapping between rows and objects is code of cart.

Extbase models and repositories
-------------------------------

* Good, because they are known to TYPO3 developers and work with the
  relations of the order and with Fluid.
* Bad, because Extbase writes the changes at the end of the request, outside
  of the transaction which checked the counts.
* Bad, because every changed model is written by the next call of
  ``persistAll()``, also if the change was not checked by a service.
