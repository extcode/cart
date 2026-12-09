.. include:: ../../Includes.rst.txt

.. _developer-shipping-labels:

===============
Shipping labels
===============

With the feature toggle ``cart.orderFulfillment`` enabled and at least one
carrier extension installed (e.g. `cart_dhl` or `cart_hermes`), the order
view of the backend module creates shipping labels for shipments and return
labels for the order via the API of the carrier.

.. important::

   The classes and interfaces of the shipping labels, including the
   ``CarrierInterface``, are marked as internal until cart 13.0. They may
   change in a minor release while the order fulfillment is behind the
   feature toggle ``cart.orderFulfillment``.

Parcel options
==============

The shop knows neither the weight nor the size of the products. The editor
maintains parcel options (table ``tx_cart_domain_model_parceloption``) in the
folder of the orders, e.g. "Parcel up to 5 kg". A parcel option defines the
carrier, its product and services, the weight and dimensions sent to the
carrier and the following values for the suggestion:

price
   The price of the contract with the carrier.

tracking
   Whether the product includes tracking.

coverage
   The value up to which the carrier is liable, including the additional
   insurance.

additional insurance
   Booked with every label if the carrier supports it.

For a shipment without label the parcel options are offered which the carrier
can send to the country of the order. Options which cover the value of the
shipped products and include tracking come first, the cheapest first, and
the first one is recommended. The site setting
``extcode.cart.shippingLabel.trackingFromValue`` allows options without
tracking for a lower value of goods.

Labels
======

Creating a shipping label writes the carrier, tracking number and tracking
URL into the shipment. A shipment has at most one active shipping label, so
every shipment of a partial delivery gets its own label.

A return label can be created together with the shipping label (put into the
parcel) or later for the order, optionally for an existing shipping label and
for a return. A return has at most one active return label, none can be
created for an accepted or rejected return. Without a chosen shipping label,
the return label refers to the shipping label of the shipment of the returned
products if they were sent in exactly one shipment.

Canceling a label cancels it via the API of the carrier if the carrier
supports it (status ``canceled``) and clears the tracking of the shipment.
Labels the carrier API cannot cancel, e.g. return labels, are only marked as
void in the shop (status ``voided``).

A label has the documents of the carrier as they are returned by its API,
e.g. the label as PDF, a QR code to hand in a return at a post office or
parcel locker without a printed label, customs documents or the receipt of
cash on delivery. The type of a document (``LabelDocumentType``) decides
what it is used for, e.g. an email to the customer can attach the label and
show the QR code inline. Each document is downloaded from the order view.

The labels are stored in ``tx_cart_domain_model_order_shippinglabel``,
their documents in ``tx_cart_domain_model_order_shippinglabel_document``.
Every created, canceled or voided label is written to the order history
with the type ``shipping_label``.

Carrier extensions
==================

A carrier extension implements
``\Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\CarrierInterface``.
The interface is tagged ``cart.shipping_label.carrier``, autoconfigured
services implementing it are registered.

*  ``getProducts()`` and ``getServices()`` list what the parcel options can
   use. The carrier APIs cannot list the products and services booked in the
   contract, so they are defined in the extension. A product defines the
   countries it can be sent to as upper case ISO 3166-1 alpha-2 codes.
*  The addresses of the requests carry the ``\TYPO3\CMS\Core\Country\Country``
   of the order address, e.g. for the alpha-3 code some carrier APIs expect.
   A label is not created for an order address with an unknown country.
*  Units are part of the names, e.g. ``ParcelOption::$weightInGram``.
   The carrier extension converts them if its API expects others.
*  ``isConfigured()``, ``createLabel()``, ``createReturnLabel()``,
   ``canCancel()`` and ``cancel()`` get a ``LabelContext`` with the site of
   the order. The access data are site settings of the carrier extension.
*  ``CreatedLabel`` carries a list of ``LabelDocument`` with type, binary
   content and media type. The title of a document is shown
   to the editor instead of its type, it is needed for the type ``other``.
*  A ``CarrierException`` is shown to the editor, e.g. with the validation
   message of the carrier API.

.. index:: Backend
