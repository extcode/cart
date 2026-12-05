.. include:: ../../Includes.rst.txt

======================================================================
Feature: #920 - Restock products of accepted cancellations and returns
======================================================================

See `Issue 920 <https://github.com/extcode/cart/issues/920>`__

Description
===========

When a cancellation or a return becomes ``accepted`` (see
:doc:`Feature-918-CreateCancellationsAndReturns`), either when it is created
as ``accepted`` or by a status change, the new event
``\Extcode\Cart\Event\Order\RestockOrderProductsEvent`` is dispatched.
``accepted`` is final, so the event is dispatched only once per cancellation
or return.

The event contains the cancellation or return and a
``\Extcode\Cart\Domain\Order\Fulfillment\Reversal\RestockProduct`` for each of its
products with the restock flag: the count, the condition and the data of the
ordered product the product extensions find their stock with (product type,
product id, identifier of the backend variant, SKU). Whoever creates the
cancellation or return decides per product whether it is restocked.

The event is dispatched after the database transaction. Listeners report
problems with ``addError()``, e.g. a product which no longer exists. The
errors are returned in the result of the ``ReversalCreationService`` and
the ``ReversalStatusChangeService``, the cancellation or return stays
``accepted``.

Ordered products of backend variants store the product id of their product
and the identifier of the backend variant (``BeVariantInterface::getId()``,
a string) in the new column ``be_variant_identifier`` of
``tx_cart_domain_model_order_product``. The extension of the product type
defines what the identifier means, e.g. the uid of the backend variant in
EXT:cart_products. It refers to the backend variant at the
time of the order: if the backend variant was changed since then, e.g. to
another combination of attributes, the stock of another variant would be
increased. Listeners are recommended to compare the SKU of the ordered
product with the current SKU of the backend variant and to report a
difference with ``addError()`` instead of restocking.

Impact
======

Run the database analyzer to add the new column.

Without listeners nothing is restocked. EXT:cart_products and EXT:cart_events
will restock their products and free their seats with own listeners.

Ordered products of backend variants of orders placed before this change have
neither the product id nor the identifier of the backend variant, listeners can not
find their stock.

.. index:: Database, PHP-API
