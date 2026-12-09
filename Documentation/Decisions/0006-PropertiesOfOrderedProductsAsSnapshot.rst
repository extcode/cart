.. include:: ../Includes.rst.txt

.. _decision-0006:

===============================================
0006 Properties of ordered products as snapshot
===============================================

:Status: accepted
:Date: 2026-11-19
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

The order fulfillment (see :ref:`decision-0002`) has to know for each ordered
product whether it is shippable, cancelable and returnable. A ticket or a
download is not shipped, a personalized product can not be returned.

The products are provided by product extensions like cart_products,
cart_events and cart_books, each with its own product records. The cart only
knows them through ``\Extcode\Cart\Domain\Model\Cart\Product`` and
``ProductInterface``.

Where does the order fulfillment get these properties from?

Decision Drivers
================

* The properties are valid at the time of the order. A product which is
  changed or deleted later does not change orders placed before.
* Each product extension decides about its products.
* No breaking change of ``ProductInterface`` in a minor release.
* Products of orders placed before keep working.

Considered Options
==================

* Store the properties with the ordered product, set by an event
* New methods of ``ProductInterface``
* Read the properties from the product record when they are needed

Decision Outcome
================

Chosen option: "Store the properties with the ordered product, set by an
event", because it keeps the state of the order at the time of the order and
needs no change of ``ProductInterface``.

* The ordered product (``tx_cart_domain_model_order_product``) gets the fields
  ``shippable``, ``cancelable`` and ``returnable``. They are set once when the
  order is persisted and not changed afterwards.
* Defaults: a product is shippable unless it is a virtual product in the cart,
  it is cancelable and returnable.
* The event ``\Extcode\Cart\Event\Order\BeforePersistOrderProductEvent`` lets
  the product extensions change the values before the ordered product is
  stored.
* Rules which depend on the time, e.g. a ticket can be canceled until 14 days
  before the event, are not stored in these fields. A product extension
  implements them in a listener of the event before the cancellation or the
  return.
* Products of orders placed before cart 12.8 are shippable, cancelable and
  returnable, the defaults of the database fields.

Consequences
============

* Good, because the properties of an order do not change when a product is
  changed or deleted.
* Good, because the product extensions add the properties without a breaking
  change.
* Bad, because a wrong value of an existing order is not corrected by
  changing the product; the editor overrides it with a reason when a
  product is canceled or returned.

Pros and Cons of the Options
============================

Store the properties with the ordered product, set by an event
--------------------------------------------------------------

* Good, because the order product is a snapshot anyway, like its title, price
  and tax.
* Good, because a product extension without a listener gets sensible
  defaults.
* Bad, because the values of orders placed before are only defaults.

New methods of ``ProductInterface``
-----------------------------------

* Good, because the cart product carries the properties explicitly.
* Bad, because every implementation of the interface breaks, which needs a
  major release.

Read the properties from the product record when they are needed
----------------------------------------------------------------

* Good, because nothing has to be stored.
* Bad, because a changed or deleted product changes orders placed before.
* Bad, because cart would need to know the product records of every product
  extension.
