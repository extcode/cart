.. include:: ../../Includes.rst.txt

====================================================================
Feature: #522 - Link from the cart to the detail page of the product
====================================================================

See `Issue #522 <https://github.com/extcode/cart/issues/522>`__

Description
===========

The title of a product in the cart links to the detail page of the product, if
the feature toggle ``cart.linkProductToDetailPage`` is enabled (since 12.11.1):

.. code-block:: php

   $GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['cart.linkProductToDetailPage'] = true;

A product extension adds the detail page to the additional data of the
product of the cart when it creates the product:

.. code-block:: php

   $detailPage = new \Extcode\Cart\Domain\Model\Cart\ProductDetailPage(
       $pageUid,
       ['tx_myextension_show' => ['action' => 'show', 'product' => $productUid]]
   );
   $detailPage->addTo($cartProduct);

The arguments are query parameters including the plugin namespace. The link is
built when the cart is rendered, so it follows the current language of the
page.

The detail page is stored under the key ``detailPage`` in the namespace
``tx_cart`` of the additional data. PHP code reads it with
``ProductDetailPage::fromAdditionals($cartProduct)``, templates with
``{product.additionals.tx_cart.detailPage}``. Like all additional data of a
product it is stored with the products of an order, too.

The key ``tx_cart`` of the additional data is reserved for values defined by
cart itself. Extensions and integrations must not store their own values under
this key; a value which is not an array is replaced when cart adds its values.

Impact
======

Without the feature toggle or without a detail page the title is shown without
a link as before.

The partial ``Cart/ProductForm/ProductList`` renders the title in the new
section ``productTitle``. Overwritten partials have to add the link
themselves.

.. index:: Frontend
