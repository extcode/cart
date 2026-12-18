.. include:: ../../Includes.rst.txt

============================================================================
Deprecation: #522 - Product image and link to the detail page off by default
============================================================================

See `Issue #522 <https://github.com/extcode/cart/issues/522>`__

Description
===========

The product list of the cart can show an image of the product and link the
title to the detail page of the product, see
:doc:`Feature-522-ProductImageInCart` and
:doc:`Feature-522-LinkFromCartToProductDetailPage`.

Shops update cart and the product extensions without expecting new output in
the cart, which their theme does not style yet. Therefore both are disabled
by default since cart 12.11.1 and enabled with the feature toggles
``cart.showProductImage`` and ``cart.linkProductToDetailPage``:

.. code-block:: php
   :caption: config/system/additional.php

   $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['cart.showProductImage'] = true;
   $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['cart.linkProductToDetailPage'] = true;

Impact
======

With cart 13.0 the feature toggles are removed. The product list of the cart
always shows the image and links the title to the detail page, if the product
extension adds them to the product of the cart.

Affected Installations
======================

All installations with a product extension which adds the image or the detail
page to the product of the cart, e.g. cart_products, and which use the partial
``Cart/ProductForm/ProductList`` of cart.

Migration
=========

Enable the feature toggles and style the image with the CSS class
``product-image`` and the link of the title in the theme of the shop. To keep
the current output with cart 13.0, override the partial
``Cart/ProductForm/ProductList``: the section ``productImage`` renders nothing
and the section ``productTitle`` only ``{product.title}``.

.. index:: Frontend
