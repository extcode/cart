.. include:: ../../Includes.rst.txt

======================================================
Feature: #949 - Shipping labels via carrier extensions
======================================================

See `Issue #949 <https://github.com/extcode/cart/issues/949>`__

Description
===========

With the feature toggle ``cart.orderFulfillment`` enabled and a carrier
extension installed, the order view of the backend module creates shipping
labels for shipments and return labels for the order or one of its returns
via the API of the carrier. Every shipment of a partial delivery gets its own
label, every return its own return label. The editor chooses a parcel option,
the cheapest option which covers the value of the shipped products and
includes tracking is recommended.

The carrier, tracking number and tracking URL of a shipment are filled from
its label. Each label keeps the documents of the carrier with their type,
e.g. the label as PDF and a QR code, which are downloaded. Labels are canceled via the carrier API; labels it cannot
cancel, e.g. return labels, are only marked as void.

See :ref:`developer-shipping-labels`.

Impact
======

Without a carrier extension nothing changes.

The new tables ``tx_cart_domain_model_parceloption``,
``tx_cart_domain_model_order_shippinglabel`` and
``tx_cart_domain_model_order_shippinglabel_document`` have to be created via
the database analyzer.

The constructor of ``\Extcode\Cart\Controller\Backend\Order\OrderController``
has a new argument.

.. index:: Backend, Database
