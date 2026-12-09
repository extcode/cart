.. include:: ../Includes.rst.txt

.. _decision-0007:

================================
0007 Derived status of the order
================================

:Status: accepted
:Date: 2026-11-25
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

The payment status and the shipping status of an order stay as a stored
summary of the operations (see :ref:`decision-0002`). The order list, the
filters, the dashboard widgets, the status mails and the payment extensions
use them.

Editors set the shipping status by hand today, e.g. ``on_hold`` or
``in_process``, and listeners react to the change, e.g. with a status mail.

Which status values are derived from the operations, and how is the derived
status written?

Decision Drivers
================

* A derived status behaves like a status set by hand: it is written to the
  order history, dispatches the events and sends the status mails.
* A listener can veto a status change, also a derived one.
* The status values which describe the work before shipping stay in the hands
  of the editor.
* Concurrent changes of the status do not overwrite each other.

Considered Options
==================

* Derive the status after the operation via the status change service
* Write the status in the transaction of the operation
* Calculate the status when it is shown, without storing it
* Derive every status value

Decision Outcome
================

Chosen option: "Derive the status after the operation via the status change
service", because a derived status then works exactly like a status set by
hand.

* After the transaction of an operation is committed, the status is derived
  and changed with ``\Extcode\Cart\Domain\Order\Status\StatusChangeService``:
  with an entry in the order history, the events before and after the change
  and the status mails. A veto keeps the stored status.
* Shipping status: ``not_required``, ``partially_shipped``, ``shipped`` and
  ``canceled`` are derived. Only shipments with the status ``shipped`` or
  ``delivered`` count as shipped. ``open``, ``on_hold`` and ``in_process``
  stay manual as long as nothing is shipped. If nothing is shipped anymore,
  e.g. after a correction, a derived status is set back to ``in_process`` and
  is manual again.
* Payment status: ``partially_refunded`` and ``refunded`` are derived from the
  sum of the refunds, only for orders which are paid. An order which was never
  paid keeps its status.
* ``partially_shipped``, ``partially_refunded`` and ``refunded`` are not
  offered in the select of the status anymore. Choosing ``shipped`` creates a
  shipment with all products which are not in a shipment yet.

Consequences
============

* Good, because the order history, the events and the status mails work for
  derived changes as for changes by hand.
* Good, because shops keep their manual workflow before shipping.
* Bad, because the operation and the derived status are written in two steps.
  After a veto or an error, the stored status differs from the operations
  until the next operation derives it again.

Pros and Cons of the Options
============================

Derive the status after the operation via the status change service
--------------------------------------------------------------------

* Good, because there is only one way to change a status, with one set of
  events.
* Bad, because the status change is not part of the transaction of the
  operation.

Write the status in the transaction of the operation
----------------------------------------------------

* Good, because the operation and the status are written atomically.
* Bad, because the events, the status mails and the veto of the status change
  service would be bypassed or run inside of the transaction, where listeners
  may take long, e.g. to send an email.

Calculate the status when it is shown, without storing it
---------------------------------------------------------

* Good, because the status can never differ from the operations.
* Bad, because the order list, the filters and the widgets query the stored
  status, and the payment extensions change it.
* Bad, because there is no status change, so no history entry, no event and no
  status mail.

Derive every status value
-------------------------

* Good, because the status always follows from the operations.
* Bad, because ``on_hold`` or ``in_process`` can not be derived from the
  operations, they describe the work of the editor before shipping.
