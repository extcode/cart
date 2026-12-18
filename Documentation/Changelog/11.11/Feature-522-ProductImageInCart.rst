.. include:: ../../Includes.rst.txt

===========================================
Feature: #522 - Show product images in cart
===========================================

See `Issue #522 <https://github.com/extcode/cart/issues/522>`__

Description
===========

The product list of the cart shows an image of the product, if the feature
toggle ``cart.showProductImage`` is enabled (since 11.11.1):

.. code-block:: php

   $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['cart.showProductImage'] = true;

The image is rendered with ``maxWidth="80"`` and ``maxHeight="80"`` and the CSS
class ``product-image``; the theme of the shop has to style it.

A product extension adds the uid of a file reference (``sys_file_reference``)
to the additional data of the product of the cart when it creates the
product:

.. code-block:: php

   (new \Extcode\Cart\Domain\Model\Cart\ProductImage($fileReference->getUid()))
       ->addTo($cartProduct);

The image is stored under the key ``image`` in the namespace ``tx_cart`` of the
additional data, which is reserved for values defined by cart itself. PHP code
reads it with ``ProductImage::fromAdditionals($cartProduct)``, templates with
``{product.additionals.tx_cart.image}``.

The new ViewHelper ``cart:fileReference`` loads the file reference and renders
its content only if the file reference still exists, so a file reference that
was deleted or hidden after the product was added does not break the cart
like ``f:image`` with ``treatIdAsReference`` would:

.. code-block:: html

   <cart:fileReference uid="{product.additionals.tx_cart.image.fileReferenceUid}" as="image">
       <f:image image="{image}" maxWidth="80" maxHeight="80"/>
   </cart:fileReference>

Impact
======

Without the feature toggle or without an image the products are shown as before.

The partial ``Cart/ProductForm/ProductList`` renders the image in the new
section ``productImage``. Overwritten partials have to add the image
themselves.

.. index:: Frontend
