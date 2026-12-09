.. include:: ../Includes.rst.txt

.. _decision-0002:

=============================================================
0002 Fulfillment through operations with lines and quantities
=============================================================

:Status: accepted
:Date: 2026-11-19
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

An order has one payment status and one shipping status. Many real orders do
not fit into them:

* An order is shipped in two parcels, one is shipped, the other one is still
  packed.
* The customer returns some products of a shipped order, or some products of
  an order are canceled before shipping. A part of the paid amount is refunded.
* Some products are not shippable, e.g. tickets and downloads.
* Some products can not be canceled or returned, e.g. personalized products.

The order as a whole has no status which describes these cases. How is the
fulfillment of an order recorded, so that partial deliveries, cancellations,
returns and refunds are possible?

Decision Drivers
================

* Quantities: three products are ordered, two are shipped, one is returned.
* Each partial delivery has its own status, carrier and tracking number.
* The order list, the filters, the dashboard widgets, the emails and the
  payment extensions work with the status of the order and keep working.
* Payment providers know transactions of the order, not its products.
* Prices, taxes and their rounding of the ordered products stay unchanged.

Considered Options
==================

* Operations with lines and quantities
* A status per ordered product
* More status values of the order, grouped in categories

Decision Outcome
================

Chosen option: "Operations with lines and quantities", like delivery notes and
credit notes in an ERP system, because it is the only option which records
quantities and several partial deliveries of the same product.

* The operations are shipments, reversals (cancellations before shipping and
  returns after shipping) and refunds. Each operation has its own status and
  lines with the ordered product and the count. The lines of a refund are
  amounts: products, the share of a discount, shipping, payment and free
  amounts.
* The state of an ordered product is derived from the counts in the
  operations: ordered, canceled, shipped, returned and refunded. It is
  calculated when needed, not stored.
* The payment status and the shipping status of the order stay. They are a
  stored summary of the operations and are updated after each operation, e.g.
  ``partially_shipped`` or ``partially_refunded``.
* The payment stays per order. A refund belongs to the order, its lines
  reference the ordered products.

Consequences
============

* Good, because partial deliveries, partial cancellations, returns and
  partial refunds are recorded with their counts.
* Good, because everything which uses the status of the order keeps working.
* Good, because a credit note mirrors the lines of the invoice.
* Bad, because the status of the order is a copy of the state of the
  operations, which has to be kept up to date.
* Bad, because cart gets several tables, services and backend forms for the
  operations.

Pros and Cons of the Options
============================

Operations with lines and quantities
------------------------------------

* Good, because each operation has its own status, dates and documents, e.g.
  the tracking number of a shipment or the credit note of a refund.
* Good, because an ordered product with a count of three is not split into
  three lines, so prices, taxes and their rounding stay untouched.
* Bad, because the state of an ordered product has to be calculated from all
  operations of the order.

A status per ordered product
----------------------------

* Good, because it is simple to store and to show.
* Bad, because one status can not express quantities, e.g. two of three
  products shipped and one returned.
* Bad, because two shipments of the same product can not have their own
  tracking numbers.

More status values of the order, grouped in categories
------------------------------------------------------

Categories like "unpaid", "paid" and "canceled" group the status values of the
order. This option was tried and dropped before it was released.

* Good, because the order list and the filters stay as they are.
* Bad, because the state belongs to the ordered products, not to the order, so
  a partial return of a shipped order still has no status.

More Information
================

* :ref:`shipments`
